const http = require('node:http');
const net = require('node:net');
const path = require('node:path');
const { spawn } = require('node:child_process');
const express = require('express');

const app = express();
const root = __dirname;
const publicPort = Number(process.env.PORT || 3000);
const phpBinary = process.env.PHP_CLI || 'php';
const phpPort = Number(process.env.PHP_PORT || publicPort + 1);
let phpServer;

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

async function freePort() {
  return new Promise((resolve, reject) => {
    const probe = net.createServer();
    probe.once('error', reject);
    probe.listen(phpPort, '127.0.0.1', () => {
      const address = probe.address();
      probe.close(error => error ? reject(error) : resolve(address.port));
    });
  });
}

async function start() {
  await freePort();
  phpServer = spawn(phpBinary, ['-S', `127.0.0.1:${phpPort}`, '-t', root], {
    cwd: root,
    stdio: ['ignore', 'inherit', 'inherit'],
    env: process.env,
  });
  phpServer.once('error', error => {
    console.error(`Could not start PHP runtime (${phpBinary}): ${error.message}`);
    process.exitCode = 1;
  });
  phpServer.once('exit', (code, signal) => {
    console.error(`PHP runtime exited (code ${code}, signal ${signal || 'none'}).`);
    process.exitCode = code || 1;
    process.kill(process.pid, 'SIGTERM');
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
