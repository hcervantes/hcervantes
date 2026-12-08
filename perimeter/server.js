/**
 * CSC8110 - Assignment 7: Solution 2 (Diagrammatic Representation)
 * Server-side Node.js program. Run: node server.js
 *
 * The server draws the room as a labeled SVG diagram, derives the unknown
 * length from the diagram's area expression (L x W = A), then walks the
 * drawn boundary side by side (top, right, bottom, left) to sum the perimeter.
 * Serves the static calculator page and a JSON API at /api/diagram.
 */
const http = require('http');
const fs = require('fs');
const path = require('path');

// ---- Diagram-driven computation (Solution 2) -------------------------------
function deriveLength(area, width) {
  // From the diagram: the area expression L x W must equal the given area.
  if (width === 0) throw new Error('Width must be non-zero.');
  return area / width;
}

function walkBoundary(length, width) {
  // Walk the drawn rectangle: top, right, bottom, left.
  return [length, width, length, width];
}

function perimeterFromDiagram(area, width) {
  const length = deriveLength(area, width);
  const sides = walkBoundary(length, width);
  const perimeter = sides.reduce((sum, side) => sum + side, 0);
  return { length, sides, perimeter };
}

function buildDiagramSvg(length, width, sides, perimeter) {
  const unit = 20; // px per foot
  const w = length * unit, h = width * unit;
  return [
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w + 160} ${h + 130}" font-family="Georgia, serif">`,
    `  <rect x="90" y="60" width="${w}" height="${h}" fill="#f5f8ff" stroke="#1f3a5f" stroke-width="3"/>`,
    `  <text x="${90 + w / 2}" y="45" font-size="18" text-anchor="middle" fill="#1f3a5f">L = ${length} ft</text>`,
    `  <text x="50" y="${60 + h / 2}" font-size="18" fill="#1f3a5f">W = ${width} ft</text>`,
    `  <text x="${90 + w / 2}" y="${60 + h / 2 + 6}" font-size="16" text-anchor="middle" fill="#1f3a5f">Area = L x W = ${length * width} sq ft</text>`,
    `  <text x="${90 + w / 2}" y="${h + 100}" font-size="16" text-anchor="middle" fill="#555">Walk boundary: ${sides.join(' + ')} = ${perimeter} ft</text>`,
    `</svg>`,
  ].join('\n');
}

// ---- Static + API server ----------------------------------------------------
const PUBLIC = __dirname;
const server = http.createServer((req, res) => {
  const url = new URL(req.url, `http://${req.headers.host}`);

  if (url.pathname.endsWith('/api/diagram')) {
    const rawWidth = url.searchParams.get('width');
    const rawArea = url.searchParams.get('area');
    const width = rawWidth === null ? 8 : Number(rawWidth);
    const area = rawArea === null ? 80 : Number(rawArea);
    if (!Number.isFinite(width) || !Number.isFinite(area) || width <= 0 || area <= 0) {
      res.writeHead(400, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ error: 'Width and area must be positive numbers.' }));
      return;
    }
    try {
      const { length, sides, perimeter } = perimeterFromDiagram(area, width);
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({
        input: { width, area },
        length,
        diagramArea: length * width,
        boundaryWalk: sides,
        perimeter,
        svg: buildDiagramSvg(length, width, sides, perimeter),
      }));
    } catch (err) {
      res.writeHead(400, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ error: err.message }));
    }
    return;
  }

  const segments = url.pathname.split('/').filter(Boolean);
  const last = segments.length ? segments[segments.length - 1] : 'index.html';
  const file = /\.[a-z]+$/i.test(last) ? last : 'index.html';
  const filePath = path.join(PUBLIC, path.normalize(file).replace(/^(\.\.[/\\])+/, ''));
  fs.readFile(filePath, (err, data) => {
    if (err) { res.writeHead(404); res.end('Not found'); return; }
    const types = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml' };
    res.writeHead(200, { 'Content-Type': types[path.extname(filePath)] || 'text/plain' });
    res.end(data);
  });
});

const PORT = process.env.PORT || 3000;
server.listen(PORT, () => console.log(`Perimeter app running at http://localhost:${PORT}`));
