/**
 * CSC8110 - Assignment 7: Solution 1 (Mathematical Equations)
 * Client-side JavaScript. Two pure functions derive the room length from the
 * area equation, then substitute it into the perimeter formula:
 *   area  = length * width  ->  length = area / width
 *   perim = 2 * (length + width)
 */

// Pure function: derive the room length from area and width.
function computeLength(area, width) {
  if (width === 0) throw new Error('Width must be non-zero.');
  return area / width;
}

// Pure function: perimeter of a rectangle.
function computePerimeter(length, width) {
  return 2 * (length + width);
}

// Pure function: full equation-based solution.
function perimeterFromEquations(area, width) {
  const length = computeLength(area, width);
  return { length, perimeter: computePerimeter(length, width) };
}

// Run Solution 1 in the browser and show the algebra steps.
function runSolution1(area, width) {
  const { length, perimeter } = perimeterFromEquations(area, width);
  const fmt = (n) => Number(n.toFixed(4)).toString();
  document.getElementById('solution1').textContent = [
    `Given:  width = ${fmt(width)} ft, area = ${fmt(area)} sq ft`,
    `Step 1: length = area / width = ${fmt(area)} / ${fmt(width)} = ${fmt(length)} ft`,
    `Step 2: perimeter = 2 * (length + width) = 2 * (${fmt(length)} + ${fmt(width)}) = ${fmt(perimeter)} ft`,
    `Result: the perimeter of the room is ${fmt(perimeter)} feet.`,
  ].join('\n');
}

// Render Solution 2 results (shared by server response and browser fallback).
function renderSolution2(data, note) {
  document.getElementById('diagram').innerHTML =
    data.svg + `<caption>Figure: diagrammatic representation (L = ${data.length} ft, area = ${data.diagramArea} sq ft).</caption>`;
  const fmt = (n) => Number(n.toFixed(4)).toString();
  document.getElementById('solution2').textContent = [
    `Diagram: area expression L x W = ${fmt(data.length)} x ${fmt(data.input.width)} = ${fmt(data.diagramArea)} sq ft (matches given area)`,
    `Walking the diagram: ${data.boundaryWalk.map(fmt).join(' + ')}`,
    `Result: the perimeter of the room is ${fmt(data.perimeter)} feet.`,
  ].join('\n');
  document.getElementById('s2note').textContent = note || '';
}

// Browser fallback for Solution 2 when the Node.js API is unavailable
// (e.g., static hosting). Identical diagram-based logic, executed locally:
// draw the labeled rectangle, equate L x W to the given area, walk the boundary.
function solution2Fallback(area, width) {
  const length = area / width;
  const boundaryWalk = [length, width, length, width]; // top, right, bottom, left
  const perimeter = boundaryWalk.reduce((sum, side) => sum + side, 0);
  const unit = 20;
  const w = length * unit, h = width * unit;
  const svg = [
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w + 160} ${h + 130}" font-family="Georgia, serif">`,
    `  <rect x="90" y="60" width="${w}" height="${h}" fill="#f5f8ff" stroke="#1f3a5f" stroke-width="3"/>`,
    `  <text x="${90 + w / 2}" y="45" font-size="18" text-anchor="middle" fill="#1f3a5f">L = ${length} ft</text>`,
    `  <text x="50" y="${60 + h / 2}" font-size="18" fill="#1f3a5f">W = ${width} ft</text>`,
    `  <text x="${90 + w / 2}" y="${60 + h / 2 + 6}" font-size="16" text-anchor="middle" fill="#1f3a5f">Area = L x W = ${length * width} sq ft</text>`,
    `  <text x="${90 + w / 2}" y="${h + 100}" font-size="16" text-anchor="middle" fill="#555">Walk boundary: ${boundaryWalk.join(' + ')} = ${perimeter} ft</text>`,
    `</svg>`,
  ].join('\n');
  return { input: { width, area }, length, diagramArea: length * width, boundaryWalk, perimeter, svg };
}

// Fetch Solution 2 from the Node.js server; fall back to the browser version.
async function runSolution2(area, width) {
  try {
    const res = await fetch('api/diagram?width=' + encodeURIComponent(width) + '&area=' + encodeURIComponent(area));
    const data = await res.json();
    if (data.error) { alert(data.error); return; }
    renderSolution2(data, 'Computed by the Node.js server.');
  } catch (err) {
    renderSolution2(solution2Fallback(area, width),
      'Node.js server not reachable (static hosting); computed in the browser with identical diagram-based logic.');
  }
}

function runBoth() {
  const width = Number(document.getElementById('width').value);
  const area = Number(document.getElementById('area').value);
  if (!width || width <= 0) { alert('Width must be a positive number.'); return; }
  if (!area || area <= 0) { alert('Area must be a positive number.'); return; }
  runSolution1(area, width);
  runSolution2(area, width);
}

runBoth(); // compute default case (8 ft, 80 sq ft) on page load
