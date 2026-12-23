#!/usr/bin/env python3
"""A stand-in Wazuh manager API for tests: TLS, Basic login giving a token, version, status summary, agents and groups. Usage: wazuh_stub.py HOST PORT CERT KEY"""
import json, ssl, sys
from http.server import BaseHTTPRequestHandler, HTTPServer

AGENTS = [{"id": "000", "name": "manager", "status": "active"},
          {"id": "001", "name": "alpha-pc", "ip": "10.9.0.1", "status": "active", "version": "Wazuh v4.9.0", "group": ["default"]},
          {"id": "002", "name": "nomatch-pc", "ip": "10.9.0.2", "status": "disconnected", "version": "Wazuh v4.9.0", "group": ["default"]}]

class H(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def send(self, code, body, ctype='application/json'):
        raw = body.encode() if isinstance(body, str) else json.dumps(body).encode()
        self.send_response(code); self.send_header('Content-Type', ctype); self.send_header('Content-Length', str(len(raw))); self.end_headers(); self.wfile.write(raw)
    def do_POST(self):
        if self.path.startswith('/security/user/authenticate'): return self.send(200, 'aaa.bbb.ccc', 'text/plain')
        self.send(404, {'error': 'no'})
    def do_GET(self):
        if self.headers.get('Authorization') != 'Bearer aaa.bbb.ccc': return self.send(401, {'error': 'auth'})
        p = self.path.split('?')[0]
        if p == '/': return self.send(200, {'data': {'api_version': sys.argv[5] if len(sys.argv) > 5 else 'v4.9.0'}})
        if p == '/agents/summary/status': return self.send(200, {'data': {'connection': {'active': 1, 'disconnected': 1, 'total': 2}}})
        if p == '/agents': return self.send(200, {'data': {'affected_items': AGENTS, 'total_affected_items': len(AGENTS)}})
        if p == '/groups': return self.send(200, {'data': {'affected_items': [{'name': 'default', 'count': 2}], 'total_affected_items': 1}})
        self.send(404, {'error': 'no'})

host, port, cert, key = sys.argv[1], int(sys.argv[2]), sys.argv[3], sys.argv[4]
srv = HTTPServer((host, port), H)
ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); ctx.load_cert_chain(cert, key)
srv.socket = ctx.wrap_socket(srv.socket, server_side=True)
srv.serve_forever()
