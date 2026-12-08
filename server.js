const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');

const ROOT = __dirname;
const HOST = process.env.HOST || '127.0.0.1';
const PORT = process.env.PORT === undefined ? 3000 : Number(process.env.PORT);

if (!Number.isInteger(PORT) || PORT < 1 || PORT > 65535) {
    throw new Error('PORT must be an integer between 1 and 65535.');
}

const CONTENT_TYPES = {
    '.html': 'text/html; charset=utf-8',
    '.css': 'text/css; charset=utf-8',
    '.js': 'text/javascript; charset=utf-8',
    '.json': 'application/json; charset=utf-8',
    '.svg': 'image/svg+xml',
    '.png': 'image/png',
    '.jpg': 'image/jpeg',
    '.jpeg': 'image/jpeg',
    '.gif': 'image/gif',
    '.ico': 'image/x-icon',
    '.woff': 'font/woff',
    '.woff2': 'font/woff2'
};

const server = http.createServer((req, res) => {
    if (req.method !== 'GET' && req.method !== 'HEAD') {
        res.writeHead(405, { Allow: 'GET, HEAD' });
        res.end('Method not allowed');
        return;
    }

    let pathname;
    try {
        pathname = decodeURIComponent(new URL(req.url, `http://${req.headers.host || 'localhost'}`).pathname);
    } catch {
        res.writeHead(400);
        res.end('Bad request');
        return;
    }

    if (pathname === '/') {
        res.writeHead(302, { Location: '/frontend/' });
        res.end();
        return;
    }

    if (pathname.includes('\0') || pathname.includes('\\') || pathname.toLowerCase().startsWith('/backend')) {
        res.writeHead(404);
        res.end('Not found');
        return;
    }

    const relativePath = pathname === '/frontend/' ? 'frontend/index.html' : pathname.slice(1);
    const filePath = path.resolve(ROOT, relativePath);
    if (!filePath.startsWith(`${ROOT}${path.sep}`)) {
        res.writeHead(404);
        res.end('Not found');
        return;
    }

    const contentType = CONTENT_TYPES[path.extname(filePath).toLowerCase()];
    if (!contentType) {
        res.writeHead(404);
        res.end('Not found');
        return;
    }

    fs.stat(filePath, (statError, stats) => {
        if (statError || !stats.isFile()) {
            res.writeHead(statError && statError.code !== 'ENOENT' ? 500 : 404);
            res.end(statError && statError.code !== 'ENOENT' ? 'Unable to read file' : 'Not found');
            if (statError && statError.code !== 'ENOENT') {
                console.error(`Unable to access ${filePath}:`, statError);
            }
            return;
        }

        res.writeHead(200, {
            'Content-Type': contentType,
            'Content-Length': stats.size,
            'X-Content-Type-Options': 'nosniff',
            'Cache-Control': 'no-cache'
        });

        if (req.method === 'HEAD') {
            res.end();
            return;
        }

        const fileStream = fs.createReadStream(filePath);
        fileStream.on('error', (error) => {
            console.error(`Unable to read ${filePath}:`, error);
            if (!res.headersSent) {
                res.writeHead(500);
                res.end('Unable to read file');
            } else {
                res.destroy(error);
            }
        });
        fileStream.pipe(res);
    });
});

server.listen(PORT, HOST, () => {
    console.log(`PrimeTech is available at http://${HOST}:${PORT}`);
    console.log('The PHP API still requires XAMPP Apache and MySQL.');
});

server.on('error', (error) => {
    console.error('Web server failed to start:', error);
    process.exitCode = 1;
});