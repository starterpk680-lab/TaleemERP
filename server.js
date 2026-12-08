const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const express = require('express');

const root = __dirname;
const port = Number(process.env.PORT || 3000);
const app = express();
app.disable('x-powered-by');
const mime = {
  '.css': 'text/css; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.svg': 'image/svg+xml',
  '.webp': 'image/webp',
  '.ico': 'image/x-icon',
};

app.use((req, res, next) => {
  res.setHeader('X-Content-Type-Options', 'nosniff');
  res.setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
  res.setHeader('X-Frame-Options', 'SAMEORIGIN');
  next();
});
app.use((req, res, next) => {
  const url = new URL(req.url || '/', `http://${req.headers.host || 'localhost'}`);
  let pathname;
  try {
    pathname = decodeURIComponent(url.pathname);
  } catch {
    return res.status(400).send('Bad request');
  }

  const relativePath = pathname === '/' ? 'index.php' : pathname.replace(/^\/+/, '');
  const filePath = path.resolve(root, relativePath);
  if (!filePath.startsWith(`${root}${path.sep}`)) {
    return res.status(404).send('Not found');
  }

  if (filePath.toLowerCase().endsWith('.php')) {
    // Hostinger PHP hosting executes this application through its PHP runtime.
    // Node-only plans have no PHP interpreter, so report that mismatch explicitly.
    return res.status(501).type('text/plain').send('TaleemERP uses PHP and MariaDB. Deploy this project on Hostinger PHP hosting with a MySQL database, or add PHP CLI to the Node runtime.');
  }

  if (!fs.existsSync(filePath) || !fs.statSync(filePath).isFile() || path.basename(filePath).startsWith('.')) {
    return res.status(404).send('Not found');
  }

  res.type(mime[path.extname(filePath).toLowerCase()] || 'application/octet-stream');
  fs.createReadStream(filePath).pipe(res);
});

app.listen(port, '0.0.0.0', () => {
  console.log(`TaleemERP Node adapter listening on port ${port}`);
});
