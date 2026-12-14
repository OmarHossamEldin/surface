#!/usr/bin/env python3
"""Exercise stock framework front controllers via the bundled PHP HTTP server."""
import http.cookiejar
import os
from pathlib import Path
import re
import socket
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
FIXTURES = ROOT / '.surface/web-framework-fixtures'
PHP = Path(os.environ.get('PHP_BIN', ROOT / '.surface/runtime/bin/php')).resolve()


def verify(framework, heading):
    project = FIXTURES / framework
    with socket.socket() as port_socket:
        port_socket.bind(('127.0.0.1', 0))
        port = port_socket.getsockname()[1]
    base = f'http://127.0.0.1:{port}'
    log_path = project / 'server.log'
    with log_path.open('w') as log:
        server = subprocess.Popen([str(PHP), '-S', f'127.0.0.1:{port}', '-t', 'public', 'public/index.php'],
                                  cwd=project, stdout=log, stderr=subprocess.STDOUT)
        try:
            for _ in range(100):
                if server.poll() is not None:
                    raise RuntimeError(f'Server exited: {log_path}')
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=.1):
                        break
                except OSError:
                    time.sleep(.05)
            else:
                raise RuntimeError(f'Server not ready: {log_path}')
            cookies = http.cookiejar.CookieJar()
            client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))

            def request(path, data=None):
                try:
                    with client.open(base + path, data=data, timeout=15) as response:
                        assert response.status == 200
                        assert response.headers.get_content_type() == 'text/html'
                        return response.geturl(), response.read().decode()
                except urllib.error.HTTPError as error:
                    raise RuntimeError(f'{error.code} at {error.url}; see {log_path}: {error.read().decode()[:1000]}') from error

            _, page = request('/')
            assert heading in page and 'Count: 0' in page, page
            match = re.search(r'name="_token"\s+value="([^"]+)"', page)
            assert match, 'Missing CSRF token'
            fields = {'_token': match.group(1)}
            for path, body, status in [
                ('/increment', b'_token=invalid', 419 if framework == 'laravel' else 403),
                ('/login', urllib.parse.urlencode({**fields, 'pin': 'wrong'}).encode(), 403),
                ('/export', None, 403),
                ('/report', None, 403),
            ]:
                try:
                    client.open(base + path, data=body, timeout=15)
                except urllib.error.HTTPError as error:
                    assert error.code == status, (path, error.code)
                else:
                    raise AssertionError(f'Unexpected access to {path}')
            url, page = request('/increment', urllib.parse.urlencode(fields).encode())
            assert url == base + '/' and 'Count: 1' in page, page
            assert len(cookies), 'No session cookie'
            _, page = request('/')
            assert 'Count: 1' in page, page
            with urllib.request.urlopen(base + '/', timeout=15) as response:
                assert 'Count: 0' in response.read().decode(), 'New client inherited a session'
            print(f'{framework}: GET render, POST redirect, cookie/session persistence and isolation passed')
        finally:
            server.terminate()
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()


if __name__ == '__main__':
    verify('laravel', 'Laravel Blade fixture')
    verify('symfony', 'Symfony Twig fixture')
