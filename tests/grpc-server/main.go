// Command grpc-server is the gRPC server the PHP integration tests run against.
//
// It serves the helloworld.Greeter service on three random ports of 127.0.0.1:
// plaintext HTTP/2, TLS, and mutual TLS (a client certificate is required).
// At startup it generates self-signed certificates and writes them as PEM
// files in the directory given by -cert-dir:
//
//	server.pem, server.key                      certificate of the TLS servers, also the CA the client trusts
//	client.pem, client.key                      client certificate (CN "grpc-php-test-client") the mutual TLS server trusts
//	untrusted-client.pem, untrusted-client.key  client certificate the mutual TLS server rejects
//
// Once the listeners are open, it prints a single JSON line on stdout:
//
//	{"insecure":"127.0.0.1:53211","tls":"127.0.0.1:53212","mtls":"127.0.0.1:53213"}
//
// It stops when its stdin is closed (the PHP test process exited) or on
// SIGINT/SIGTERM. Logs go to stderr.
//
// The request name drives the behaviour of SayHello and SayHelloBidiStream:
//
//	"error:<code>"   fail with the gRPC status <code> (an integer) and the message "requested error: 100% é",
//	                 which grpc-message carries percent-encoded
//	"sleep:<dur>"    wait <dur> (a Go duration such as 300ms) before answering "Hello sleep:<dur>",
//	                 or fail with DEADLINE_EXCEEDED or CANCELLED if the call ends first
//	"stall:<dur>"    like "sleep:<dur>", but ignores the deadline and the cancellation of the call
//	"deadline"       answer "Hello deadline in <n>ms", the time left before the deadline of the call
//	                 (sent by the client in grpc-timeout), or "Hello no deadline"
//	"header:<name>"  answer "<name>=<values>", the values of that request header joined with ","
//	"whoami"         answer "Hello <CN>", the common name of the client certificate, or "Hello anonymous"
//	anything else    answer "Hello <name>"
//
// ManyReply answers "Hello <name> #1" to "Hello <name> #3". For "forever", it sends
// one reply every 20ms until the call ends. For "large:<count>", it sends <count>
// replies of 1 MiB each. For "error:<code>", "header:<name>" and "deadline", it
// sends the single answer of SayHello (or fails the same way).
// ManyGreats answers "Hello " followed by every received name joined with ", ".
// A received "header:<name>" or "deadline" stands for the answer of SayHello;
// a received "error:<code>" fails the call.
package main

import (
	"context"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/json"
	"encoding/pem"
	"errors"
	"flag"
	"fmt"
	"io"
	"log"
	"math/big"
	"net"
	"os"
	"os/signal"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
	"time"

	"google.golang.org/grpc"
	"google.golang.org/grpc/codes"
	"google.golang.org/grpc/credentials"
	"google.golang.org/grpc/metadata"
	"google.golang.org/grpc/peer"
	"google.golang.org/grpc/status"

	pb "github.com/swagindustries/grpc-php/tests/grpc-server/helloworld"
)

type greeter struct {
	pb.UnimplementedGreeterServer
}

func greet(ctx context.Context, name string) (*pb.HelloReply, error) {
	switch {
	case strings.HasPrefix(name, "error:"):
		code, err := strconv.Atoi(strings.TrimPrefix(name, "error:"))
		if err != nil {
			return nil, status.Errorf(codes.InvalidArgument, "invalid error code in %q", name)
		}
		return nil, status.Error(codes.Code(code), "requested error: 100% é")

	case strings.HasPrefix(name, "sleep:"):
		duration, err := time.ParseDuration(strings.TrimPrefix(name, "sleep:"))
		if err != nil {
			return nil, status.Errorf(codes.InvalidArgument, "invalid duration in %q", name)
		}
		select {
		case <-time.After(duration):
		case <-ctx.Done():
			return nil, status.FromContextError(ctx.Err()).Err()
		}

	case strings.HasPrefix(name, "stall:"):
		duration, err := time.ParseDuration(strings.TrimPrefix(name, "stall:"))
		if err != nil {
			return nil, status.Errorf(codes.InvalidArgument, "invalid duration in %q", name)
		}
		time.Sleep(duration)

	case name == "deadline":
		deadline, ok := ctx.Deadline()
		if !ok {
			return &pb.HelloReply{Message: "Hello no deadline"}, nil
		}
		return &pb.HelloReply{Message: fmt.Sprintf("Hello deadline in %dms", time.Until(deadline).Milliseconds())}, nil

	case name == "whoami":
		if p, ok := peer.FromContext(ctx); ok {
			if info, ok := p.AuthInfo.(credentials.TLSInfo); ok && len(info.State.PeerCertificates) > 0 {
				return &pb.HelloReply{Message: "Hello " + info.State.PeerCertificates[0].Subject.CommonName}, nil
			}
		}
		return &pb.HelloReply{Message: "Hello anonymous"}, nil

	case strings.HasPrefix(name, "header:"):
		header := strings.TrimPrefix(name, "header:")
		md, _ := metadata.FromIncomingContext(ctx)
		return &pb.HelloReply{Message: header + "=" + strings.Join(md.Get(header), ",")}, nil
	}

	return &pb.HelloReply{Message: "Hello " + name}, nil
}

func (greeter) SayHello(ctx context.Context, request *pb.HelloRequest) (*pb.HelloReply, error) {
	return greet(ctx, request.GetName())
}

func (greeter) SayHelloBidiStream(stream grpc.BidiStreamingServer[pb.HelloRequest, pb.HelloReply]) error {
	for {
		request, err := stream.Recv()
		if errors.Is(err, io.EOF) {
			return nil
		}
		if err != nil {
			return err
		}

		reply, err := greet(stream.Context(), request.GetName())
		if err != nil {
			return err
		}
		if err := stream.Send(reply); err != nil {
			return err
		}
	}
}

// isSingleAnswer tells whether the name asks for an error, a header echo or the deadline.
func isSingleAnswer(name string) bool {
	return strings.HasPrefix(name, "error:") || strings.HasPrefix(name, "header:") || name == "deadline"
}

func (greeter) ManyReply(request *pb.HelloRequest, stream grpc.ServerStreamingServer[pb.HelloReply]) error {
	if isSingleAnswer(request.GetName()) {
		reply, err := greet(stream.Context(), request.GetName())
		if err != nil {
			return err
		}
		return stream.Send(reply)
	}

	if request.GetName() == "forever" {
		ticker := time.NewTicker(20 * time.Millisecond)
		defer ticker.Stop()
		for i := 1; ; i++ {
			select {
			case <-stream.Context().Done():
				return status.FromContextError(stream.Context().Err()).Err()
			case <-ticker.C:
				if err := stream.Send(&pb.HelloReply{Message: fmt.Sprintf("Hello forever #%d", i)}); err != nil {
					return err
				}
			}
		}
	}

	if count, ok := strings.CutPrefix(request.GetName(), "large:"); ok {
		n, err := strconv.Atoi(count)
		if err != nil {
			return status.Errorf(codes.InvalidArgument, "invalid count in %q", request.GetName())
		}
		reply := &pb.HelloReply{Message: strings.Repeat("x", 1<<20)}
		for i := 0; i < n; i++ {
			if err := stream.Send(reply); err != nil {
				return err
			}
		}
		return nil
	}

	for i := 1; i <= 3; i++ {
		if err := stream.Send(&pb.HelloReply{Message: fmt.Sprintf("Hello %s #%d", request.GetName(), i)}); err != nil {
			return err
		}
	}

	return nil
}

func (greeter) ManyGreats(stream grpc.ClientStreamingServer[pb.HelloRequest, pb.HelloReply]) error {
	var names []string
	for {
		request, err := stream.Recv()
		if errors.Is(err, io.EOF) {
			return stream.SendAndClose(&pb.HelloReply{Message: "Hello " + strings.Join(names, ", ")})
		}
		if err != nil {
			return err
		}

		name := request.GetName()
		if isSingleAnswer(name) {
			reply, err := greet(stream.Context(), name)
			if err != nil {
				return err
			}
			name = reply.GetMessage()
		}
		names = append(names, name)
	}
}

type selfSigned struct {
	certificate tls.Certificate
	leaf        *x509.Certificate
}

// newSelfSigned creates a self-signed certificate, which is its own CA. A server
// certificate is valid for 127.0.0.1 and localhost; a client one is for client auth.
// Its PEM files are written as <dir>/<name>.pem and <dir>/<name>.key.
func newSelfSigned(dir, name, commonName string, server bool) (selfSigned, error) {
	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return selfSigned{}, err
	}

	template := &x509.Certificate{
		SerialNumber:          big.NewInt(time.Now().UnixNano()),
		Subject:               pkix.Name{CommonName: commonName},
		NotBefore:             time.Now().Add(-time.Hour),
		NotAfter:              time.Now().Add(24 * time.Hour),
		KeyUsage:              x509.KeyUsageDigitalSignature | x509.KeyUsageCertSign,
		ExtKeyUsage:           []x509.ExtKeyUsage{x509.ExtKeyUsageClientAuth},
		BasicConstraintsValid: true,
		IsCA:                  true,
	}
	if server {
		template.ExtKeyUsage = []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth}
		template.DNSNames = []string{"localhost"}
		template.IPAddresses = []net.IP{net.ParseIP("127.0.0.1")}
	}

	der, err := x509.CreateCertificate(rand.Reader, template, template, &key.PublicKey, key)
	if err != nil {
		return selfSigned{}, err
	}
	leaf, err := x509.ParseCertificate(der)
	if err != nil {
		return selfSigned{}, err
	}
	keyDer, err := x509.MarshalPKCS8PrivateKey(key)
	if err != nil {
		return selfSigned{}, err
	}

	if err := os.WriteFile(filepath.Join(dir, name+".pem"), pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: der}), 0o644); err != nil {
		return selfSigned{}, err
	}
	if err := os.WriteFile(filepath.Join(dir, name+".key"), pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: keyDer}), 0o600); err != nil {
		return selfSigned{}, err
	}

	return selfSigned{certificate: tls.Certificate{Certificate: [][]byte{der}, PrivateKey: key}, leaf: leaf}, nil
}

func main() {
	certDir := flag.String("cert-dir", "", "existing directory where the PEM certificates and keys are written (required)")
	flag.Parse()
	if *certDir == "" {
		log.Fatal("-cert-dir is required")
	}

	server, err := newSelfSigned(*certDir, "server", "localhost", true)
	if err != nil {
		log.Fatalf("cannot create the server certificate: %v", err)
	}
	client, err := newSelfSigned(*certDir, "client", "grpc-php-test-client", false)
	if err != nil {
		log.Fatalf("cannot create the client certificate: %v", err)
	}
	if _, err := newSelfSigned(*certDir, "untrusted-client", "untrusted", false); err != nil {
		log.Fatalf("cannot create the untrusted client certificate: %v", err)
	}
	trustedClients := x509.NewCertPool()
	trustedClients.AddCert(client.leaf)

	servers := map[string]*grpc.Server{
		"insecure": grpc.NewServer(),
		"tls": grpc.NewServer(grpc.Creds(credentials.NewTLS(&tls.Config{
			Certificates: []tls.Certificate{server.certificate},
		}))),
		"mtls": grpc.NewServer(grpc.Creds(credentials.NewTLS(&tls.Config{
			Certificates: []tls.Certificate{server.certificate},
			ClientAuth:   tls.RequireAndVerifyClientCert,
			ClientCAs:    trustedClients,
		}))),
	}

	addresses := map[string]string{}
	for name, grpcServer := range servers {
		listener, err := net.Listen("tcp", "127.0.0.1:0")
		if err != nil {
			log.Fatalf("cannot listen: %v", err)
		}
		addresses[name] = listener.Addr().String()

		pb.RegisterGreeterServer(grpcServer, greeter{})
		go func() {
			if err := grpcServer.Serve(listener); err != nil {
				log.Println(err)
			}
		}()
	}

	line, _ := json.Marshal(addresses)
	fmt.Println(string(line))

	stop := make(chan os.Signal, 1)
	signal.Notify(stop, syscall.SIGINT, syscall.SIGTERM)
	go func() {
		_, _ = io.Copy(io.Discard, os.Stdin)
		stop <- syscall.SIGTERM
	}()
	<-stop

	for _, grpcServer := range servers {
		grpcServer.Stop()
	}
}
