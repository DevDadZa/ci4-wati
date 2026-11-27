# @package     DevDad CI4 WATI
# @author      Alwyn C. Joubert (DevDad)
# @title       Local HTTPS transport test fixture
# @copyright   Copyright (c) 2026 Alwyn C. Joubert (DevDad)
# @license     Proprietary License
"""Loopback-only server. Accepts fixture tokens and data, never WATI credentials."""
import argparse
import json
import ssl
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_POST(self):
        if self.headers.get('Authorization') != 'Bearer fixture-only':
            self.send_response(401)
            self.end_headers()
            return
        # Drain the POST body before responding, including for redirects. Closing
        # a Linux socket with unread request data can reset the TLS connection.
        body = self.rfile.read(int(self.headers.get('Content-Length', '0')))
        if self.path == '/slow':
            time.sleep(3)
        if self.path == '/redirect':
            self.send_response(302)
            self.send_header('Location', '/echo')
            self.send_header('Content-Length', '0')
            self.end_headers()
            return
        response = json.dumps({
            'authorization': self.headers.get('Authorization'),
            'content_type': self.headers.get('Content-Type'),
            'payload': json.loads(body),
        }).encode()
        self.send_response(200)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(response)))
        self.end_headers()
        try:
            self.wfile.write(response)
        except (BrokenPipeError, ConnectionResetError, ssl.SSLError):
            pass


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--cert', required=True)
    parser.add_argument('--key', required=True)
    args = parser.parse_args()
    server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.load_cert_chain(args.cert, args.key)
    server.socket = context.wrap_socket(server.socket, server_side=True)
    print(f'https://127.0.0.1:{server.server_port}', flush=True)
    server.serve_forever()

# // Colossians 3:23 - Whatever you do, work at it with all your heart.
