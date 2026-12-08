const http = require('node:http');
const net = require('node:net');
const { spawn } = require('node:child_process');
const express = require('express');

const app = express();
const root = __dirname;
const publicPort = Number(process.env.PORT || 3000);
const phpBinary = process.env.PHP_CLI || 'php';
const requestedPhpPort = Number(process.env.PHP_PORT || 0);
let phpPort = requestedPhpPort;
let phpServer;
let phpReady = false;
let phpFailure = '';

app.disable('x-powered-by');
app.use((req, res, next) => {
  res.setHeader('X-Content-Type-Options', 'nosniff');
  res.setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
  res.setHeader('X-Frame-Options', 'SAMEORIGIN');
  const pathname = new URL(req.originalUrl, 'http://localhost').pathname;
  if (/\/(?:config\.php|\.env|\.git)(?:\/|$)/i.test(pathname)) return res.sendStatus(404);
  next();
});

app.use((req, res) => {
  if (!phpReady) {
    return res.status(503).type('text/plain').send(phpFailure || 'TaleemERP is starting its PHP runtime. Please retry in a moment.');
  }
  const upstream = http.request({
    hostname: '127.0.0.1',
    port: phpPort,
    path: req.originalUrl,
    method: req.method,
    headers: { ...req.headers, host: req.headers.host || 'localhost' },
  }, response => {
    res.writeHead(response.statusCode || 502, response.headers);
    response.pipe(res);
  });
  upstream.on('error', () => {
    if (!res.headersSent) res.status(503).type('text/plain').send('TaleemERP PHP runtime is starting or unavailable. Ensure PHP 8.1+ is installed and set PHP_CLI if its executable is not named php.');
  });
  req.pipe(upstream);
});

async function freePort(port = 0) {
  return new Promise((resolve, reject) => {
    const probe = net.createServer();
    probe.once('error', reject);
    probe.listen(port, '127.0.0.1', () => {
      const address = probe.address();
      probe.close(error => error ? reject(error) : resolve(address.port));
    });
  });
}

async function start() {
  phpPort = await freePort(requestedPhpPort);
  phpServer = spawn(phpBinary, ['-S', `127.0.0.1:${phpPort}`, '-t', root], {
    cwd: root,
    stdio: ['ignore', 'inherit', 'inherit'],
    env: process.env,
  });
  phpServer.once('spawn', () => {
    phpReady = true;
    console.log(`PHP runtime started on ${phpPort}.`);
  });
  phpServer.once('error', error => {
    phpFailure = `PHP runtime could not start (${phpBinary}): ${error.message}. TaleemERP requires PHP 8.1+.`;
    console.error(phpFailure);
  });
  phpServer.once('exit', (code, signal) => {
    phpReady = false;
    phpFailure = `PHP runtime exited (code ${code}, signal ${signal || 'none'}). Restart the TaleemERP application.`;
    console.error(phpFailure);
  });
  const server = app.listen(publicPort, '0.0.0.0', () => {
    console.log(`TaleemERP listening on port ${publicPort}; PHP runtime on ${phpPort}.`);
  });
  const shutdown = () => {
    server.close();
    if (phpServer && !phpServer.killed) phpServer.kill('SIGTERM');
  };
  process.once('SIGTERM', shutdown);
  process.once('SIGINT', shutdown);
}

start().catch(error => {
  console.error(`TaleemERP could not start: ${error.message}`);
  process.exit(1);
});
