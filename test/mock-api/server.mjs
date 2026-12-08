/**
 * A stand-in for the FastComments Pages API that records every request.
 *
 *   GET    /api/v1/pages/by-url-id?urlId=X  -> a page with id "page-X" (none for urlIds starting with "missing-")
 *   PATCH  /api/v1/pages/:id                -> success
 *   DELETE /api/v1/pages/:id                -> success
 *   GET    /__requests                      -> the recorded requests
 *   DELETE /__requests                      -> clears them
 */

import { createServer } from 'node:http';

const API_KEY = 'test-secret';
let requests = [];

function send(res, status, body) {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(body));
}

createServer((req, res) => {
    let body = '';
    req.on('data', (chunk) => { body += chunk; });
    req.on('end', () => {
        const url = new URL(req.url, 'http://mockapi');

        if (url.pathname === '/__requests') {
            if (req.method === 'DELETE') {
                requests = [];
            }
            send(res, 200, requests);
            return;
        }

        requests.push({
            method: req.method,
            path: url.pathname,
            query: Object.fromEntries(url.searchParams),
            apiKey: req.headers['x-api-key'] || null,
            body: body ? JSON.parse(body) : null,
        });

        if (req.headers['x-api-key'] !== API_KEY) {
            send(res, 401, { status: 'failed', code: 'invalid-api-key' });
            return;
        }

        if (req.method === 'GET' && url.pathname === '/api/v1/pages/by-url-id') {
            const urlId = url.searchParams.get('urlId') || '';
            send(res, 200, urlId.startsWith('missing-') ? { status: 'success' } : { status: 'success', page: { id: 'page-' + urlId, urlId } });
            return;
        }

        if ((req.method === 'PATCH' || req.method === 'DELETE') && url.pathname.startsWith('/api/v1/pages/')) {
            send(res, 200, { status: 'success' });
            return;
        }

        send(res, 404, { status: 'failed', code: 'not-found' });
    });
}).listen(9000, () => console.log('mock FastComments API on :9000'));
