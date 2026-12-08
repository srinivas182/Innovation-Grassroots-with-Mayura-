// S10.2 Mirrors production, where the web server compresses responses (gzip) and caches hashed
// assets for a year. The 4G checks go through this proxy; the app itself runs on `php artisan serve`.
import http from 'node:http';
import zlib from 'node:zlib';

const target = { host: '127.0.0.1', port: 8123 };
const compressible = /text|javascript|json|css|svg|xml/;

http.createServer((req, res) => {
    const upstream = http.request(
        {
            ...target,
            method: req.method,
            path: req.url,
            headers: { ...req.headers, host: `${target.host}:${target.port}`, 'accept-encoding': 'identity' },
        },
        (up) => {
            const headers = { ...up.headers };
            if (req.url?.startsWith('/build/assets/')) {
                headers['cache-control'] = 'public, max-age=31536000, immutable';
            }
            const gzip = /gzip/.test(String(req.headers['accept-encoding'] ?? '')) && compressible.test(String(up.headers['content-type'] ?? ''));
            if (!gzip) {
                res.writeHead(up.statusCode ?? 502, headers);
                up.pipe(res);
                return;
            }
            delete headers['content-length'];
            headers['content-encoding'] = 'gzip';
            headers.vary = 'Accept-Encoding';
            res.writeHead(up.statusCode ?? 502, headers);
            up.pipe(zlib.createGzip()).pipe(res);
        },
    );
    upstream.on('error', () => {
        res.writeHead(502);
        res.end();
    });
    req.pipe(upstream);
}).listen(8124, '127.0.0.1');
