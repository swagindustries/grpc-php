// Command grpc-server is the gRPC server the PHP integration tests run against.
//
// It serves the helloworld.Greeter service twice, on two random ports of
// 127.0.0.1: once over plaintext HTTP/2 and once over TLS, with a self-signed
// certificate generated at startup and written to the path given by -cert-out.
// Once both listeners are open, it prints a single JSON line on stdout:
//
//	{"insecure":"127.0.0.1:53211","tls":"127.0.0.1:53212"}
//
// It stops when its stdin is closed (the PHP test process exited) or on
// SIGINT/SIGTERM. Logs go to stderr.
//
// The request name drives the behaviour of SayHello and SayHelloBidiStream:
//
//	"error:<code>"   fail with the gRPC status <code> (an integer) and the message "requested error: 100% é",
//	                 which grpc-message carries percent-encoded
//	"sleep:<dur>"    wait <dur> (a Go duration such as 300ms) before answering "Hello sleep:<dur>"
//	"header:<name>"  answer "<name>=<values>", the values of that request header joined with ","
//	anything else    answer "Hello <name>"
//
// ManyReply answers "Hello <name> #1" to "Hello <name> #3". For "forever", it sends
// one reply every 20ms until the client cancels the call. For "error:<code>" and
// "header:<name>", it sends the single answer of SayHello (or fails the same way).
// ManyGreats answers "Hello " followed by every received name joined with ", ".
// A received "header:<name>" stands for "<name>=<values>"; a received
// "error:<code>" fails the call.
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
	"strconv"
	"strings"
	"syscall"
	"time"

	"google.golang.org/grpc"
	"google.golang.org/grpc/codes"
	"google.golang.org/grpc/credentials"
	"google.golang.org/grpc/metadata"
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

// isSingleAnswer tells whether the name asks for an error or a header echo.
func isSingleAnswer(name string) bool {
	return strings.HasPrefix(name, "error:") || strings.HasPrefix(name, "header:")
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

// selfSignedCertificate creates a certificate valid for 127.0.0.1 and localhost,
// usable both as the server certificate and as the CA the client trusts.
func selfSignedCertificate() (tls.Certificate, []byte, error) {
	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return tls.Certificate{}, nil, err
	}

	template := &x509.Certificate{
		SerialNumber:          big.NewInt(time.Now().UnixNano()),
		Subject:               pkix.Name{CommonName: "localhost"},
		NotBefore:             time.Now().Add(-time.Hour),
		NotAfter:              time.Now().Add(24 * time.Hour),
		KeyUsage:              x509.KeyUsageDigitalSignature | x509.KeyUsageCertSign,
		ExtKeyUsage:           []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth},
		BasicConstraintsValid: true,
		IsCA:                  true,
		DNSNames:              []string{"localhost"},
		IPAddresses:           []net.IP{net.ParseIP("127.0.0.1")},
	}

	der, err := x509.CreateCertificate(rand.Reader, template, template, &key.PublicKey, key)
	if err != nil {
		return tls.Certificate{}, nil, err
	}

	return tls.Certificate{Certificate: [][]byte{der}, PrivateKey: key},
		pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: der}),
		nil
}

func main() {
	certOut := flag.String("cert-out", "", "path where the PEM certificate of the TLS server is written (required)")
	flag.Parse()
	if *certOut == "" {
		log.Fatal("-cert-out is required")
	}

	certificate, certificatePem, err := selfSignedCertificate()
	if err != nil {
		log.Fatalf("cannot create the TLS certificate: %v", err)
	}
	if err := os.WriteFile(*certOut, certificatePem, 0o644); err != nil {
		log.Fatalf("cannot write the TLS certificate: %v", err)
	}

	insecureListener, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		log.Fatalf("cannot listen: %v", err)
	}
	tlsListener, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		log.Fatalf("cannot listen: %v", err)
	}

	insecureServer := grpc.NewServer()
	pb.RegisterGreeterServer(insecureServer, greeter{})
	tlsServer := grpc.NewServer(grpc.Creds(credentials.NewTLS(&tls.Config{Certificates: []tls.Certificate{certificate}})))
	pb.RegisterGreeterServer(tlsServer, greeter{})

	serve := func(server *grpc.Server, listener net.Listener) {
		if err := server.Serve(listener); err != nil {
			log.Println(err)
		}
	}
	go serve(insecureServer, insecureListener)
	go serve(tlsServer, tlsListener)

	addresses, _ := json.Marshal(map[string]string{
		"insecure": insecureListener.Addr().String(),
		"tls":      tlsListener.Addr().String(),
	})
	fmt.Println(string(addresses))

	stop := make(chan os.Signal, 1)
	signal.Notify(stop, syscall.SIGINT, syscall.SIGTERM)
	go func() {
		_, _ = io.Copy(io.Discard, os.Stdin)
		stop <- syscall.SIGTERM
	}()
	<-stop

	insecureServer.Stop()
	tlsServer.Stop()
}
