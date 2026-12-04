#!/usr/bin/env node
/**
 * Generates the Pulse demonstration media: themes/pulse/common/images/demo/media/*.{mp4,jpg}.
 *
 *   node bin/builder/pulse/generate-demo-media.mjs
 *
 * Every frame is drawn procedurally on a canvas in headless Chromium (Playwright from tests/e2e) and
 * recorded with MediaRecorder as H.264 MP4: original artwork, no third-party footage or images, no
 * network access. Demo fixtures only (the demo_* presets); production presets never reference them.
 * Output is not byte-for-byte reproducible (encoder timing), so commit the files once and rerun only
 * to change the artwork.
 *
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

import { createRequire } from 'node:module';
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..');
const require = createRequire(join(root, 'tests', 'e2e', 'package.json'));
const { chromium } = require('playwright');
const out = join(root, 'themes', 'pulse', 'common', 'images', 'demo', 'media');
mkdirSync(out, { recursive: true });

// [file, scene, hue shift, width, height, seconds, bits per second]
const clips = [
    ['featured', 'synth', 0, 960, 540, 8, 1200000],
    // Live now: base palettes.
    ['live-01', 'synth', 0, 640, 360, 4, 450000],
    ['live-02', 'arena', 0, 640, 360, 4, 450000],
    ['live-03', 'paint', 0, 640, 360, 4, 450000],
    ['live-04', 'voyage', 0, 640, 360, 4, 450000],
    ['live-05', 'quest', 0, 640, 360, 4, 450000],
    ['live-06', 'drift', 0, 640, 360, 4, 450000],
    // Recommended videos 1-6 (hover previews): shifted palettes.
    ['video-01', 'drift', 140, 640, 360, 4, 450000],
    ['video-02', 'quest', 90, 640, 360, 4, 450000],
    ['video-03', 'synth', 200, 640, 360, 4, 450000],
    ['video-04', 'voyage', 60, 640, 360, 4, 450000],
    ['video-05', 'paint', 160, 640, 360, 4, 450000],
    ['video-06', 'arena', 120, 640, 360, 4, 450000],
    // Shorts (9:16).
    ['short-01', 'swirl', 0, 360, 640, 4, 400000],
    ['short-02', 'bounce', 0, 360, 640, 4, 400000],
];

// [file, scene, hue, width, height, time, caption]
const stills = [
    ['thumb-01', 'drift', 140, 640, 360, 1.2, 'NEON HIGHWAY'],
    ['thumb-02', 'quest', 90, 640, 360, 1.6, 'WALL JUMPS!'],
    ['thumb-03', 'synth', 200, 640, 360, 2.0, 'PATCH #14'],
    ['thumb-04', 'voyage', 60, 640, 360, 2.5, 'WARP 9'],
    ['thumb-05', 'paint', 160, 640, 360, 3.6, 'AUTUMN SKY'],
    ['thumb-06', 'arena', 120, 640, 360, 1.4, 'POSITIONING'],
    ['thumb-07', 'quest', 300, 640, 360, 3.1, 'ANY% ROUTE'],
    ['thumb-08', 'drift', 40, 640, 360, 2.7, 'WEEKEND BUILD'],
    ['thumb-09', 'voyage', 250, 640, 360, 0.8, 'NEW WORLDS'],
    ['thumb-10', 'paint', 20, 640, 360, 3.9, 'SKIES 101'],
    ['thumb-11', 'synth', 100, 640, 360, 1.1, 'LO-FI MIX'],
    ['thumb-12', 'arena', 280, 640, 360, 2.9, 'TOP 10'],
    ['short-03', 'swirl', 120, 360, 640, 1.5, ''],
    ['short-04', 'bounce', 200, 360, 640, 2.2, ''],
    ['short-05', 'swirl', 260, 360, 640, 2.8, ''],
    ['short-06', 'bounce', 80, 360, 640, 0.9, ''],
];

const page = `<!doctype html><html><body style="margin:0;background:#000"><canvas id="c"></canvas><script>
const TAU = Math.PI * 2;
const rng = (seed) => () => ((seed = (seed * 16807) % 2147483647) - 1) / 2147483646;
const hsl = (h, s, l, a = 1) => 'hsla(' + (((h % 360) + 360) % 360) + ',' + s + '%,' + l + '%,' + a + ')';

const scenes = {
  // Synthwave road: sun, mountains, scrolling perspective grid, a car.
  drift(x, w, h, t, H) {
    const sky = x.createLinearGradient(0, 0, 0, h * 0.6);
    sky.addColorStop(0, hsl(260 + H, 70, 12)); sky.addColorStop(1, hsl(320 + H, 80, 45));
    x.fillStyle = sky; x.fillRect(0, 0, w, h);
    const sr = h * 0.24, sx = w / 2, sy = h * 0.5;
    const sun = x.createLinearGradient(0, sy - sr, 0, sy);
    sun.addColorStop(0, hsl(50 + H, 100, 65)); sun.addColorStop(1, hsl(330 + H, 100, 60));
    x.save(); x.beginPath(); x.arc(sx, sy, sr, Math.PI, 0); x.clip(); x.fillStyle = sun; x.fillRect(sx - sr, sy - sr, sr * 2, sr);
    x.fillStyle = hsl(320 + H, 80, 45);
    for (let i = 0; i < 6; i++) { const y = sy - sr * 0.45 + i * sr * 0.1 + ((t * 8) % (sr * 0.1)); x.fillRect(sx - sr, y, sr * 2, 2 + i); }
    x.restore();
    x.fillStyle = hsl(270 + H, 60, 10);
    x.beginPath(); x.moveTo(0, h * 0.5);
    for (let i = 0; i <= 12; i++) x.lineTo(i * w / 12, h * 0.5 - (i % 3 === 1 ? h * 0.12 : i % 2 ? h * 0.05 : h * 0.08));
    x.lineTo(w, h * 0.5); x.fill();
    x.fillStyle = hsl(260 + H, 70, 6); x.fillRect(0, h * 0.5, w, h * 0.5);
    x.strokeStyle = hsl(300 + H, 100, 60); x.lineWidth = 1.5;
    for (let i = -10; i <= 10; i++) { x.beginPath(); x.moveTo(w / 2 + i * 6, h * 0.5); x.lineTo(w / 2 + i * w * 0.18, h); x.stroke(); }
    for (let i = 0; i < 12; i++) { const p = ((i + (t * 1.5) % 1) / 12) ** 2; const y = h * 0.5 + p * h * 0.5; x.beginPath(); x.moveTo(0, y); x.lineTo(w, y); x.stroke(); }
    const cx = w / 2 + Math.sin(t * 1.3) * w * 0.06, cy = h * 0.82;
    x.fillStyle = hsl(190 + H, 90, 55); x.fillRect(cx - w * 0.07, cy - h * 0.05, w * 0.14, h * 0.07);
    x.fillStyle = hsl(200 + H, 40, 15); x.fillRect(cx - w * 0.05, cy - h * 0.09, w * 0.1, h * 0.045);
    x.fillStyle = hsl(0, 100, 60); x.fillRect(cx - w * 0.065, cy - h * 0.02, w * 0.025, h * 0.015); x.fillRect(cx + w * 0.04, cy - h * 0.02, w * 0.025, h * 0.015);
  },
  // Side-scrolling platformer: parallax hills, tiles, a jumping hero, coins.
  quest(x, w, h, t, H) {
    x.fillStyle = hsl(200 + H, 70, 70); x.fillRect(0, 0, w, h);
    const s = h / 12, off = (t * s * 3) % (s * 2);
    x.fillStyle = hsl(140 + H, 35, 55);
    for (let i = -1; i < 8; i++) { const cx = i * w / 5 - (t * s) % (w / 5); x.beginPath(); x.arc(cx, h * 0.75, w / 7, Math.PI, 0); x.fill(); }
    x.fillStyle = '#fff'; for (let i = 0; i < 4; i++) { const cx = (i * w / 3 - t * s * 0.5) % (w + s * 4); x.fillRect(cx, s * (1.5 + i % 2), s * 3, s * 0.8); x.fillRect(cx + s * 0.6, s * (1.1 + i % 2), s * 1.6, s * 0.6); }
    for (let i = -1; i < w / s + 2; i++) {
      const gx = i * s * 2 - off;
      x.fillStyle = hsl(110 + H, 55, 40); x.fillRect(gx, h - s * 2.5, s * 2, s * 0.5);
      x.fillStyle = hsl(30 + H, 45, 35); x.fillRect(gx, h - s * 2, s * 2, s * 2);
      x.fillStyle = hsl(30 + H, 45, 28); x.fillRect(gx + s * 0.2, h - s * 1.6, s * 0.6, s * 0.5);
    }
    for (let i = 0; i < 6; i++) { const px = ((i * s * 4 - t * s * 3) % (w + s * 4) + w + s * 4) % (w + s * 4) - s * 2; const bob = Math.sin(t * 5 + i) * s * 0.15;
      x.fillStyle = hsl(48, 100, 55); x.beginPath(); x.ellipse(px, h - s * 5 + bob, s * 0.3 * Math.abs(Math.cos(t * 3 + i)) + 2, s * 0.35, 0, 0, TAU); x.fill(); }
    x.fillStyle = hsl(30 + H, 45, 35); x.fillRect(w * 0.6 - off, h - s * 6, s * 4, s * 0.8);
    const jump = Math.abs(Math.sin(t * 2.4)) * s * 2.8, hx = w * 0.3, hy = h - s * 2.5 - s * 1.4 - jump;
    x.fillStyle = hsl(355 + H, 75, 55); x.fillRect(hx, hy, s * 1.1, s * 1.4);
    x.fillStyle = '#fff'; x.fillRect(hx + s * 0.6, hy + s * 0.3, s * 0.3, s * 0.3);
    x.fillStyle = '#111'; x.fillRect(hx + s * 0.72, hy + s * 0.38, s * 0.14, s * 0.16);
  },
  // Music visualiser: bars, a circular waveform and a glow.
  synth(x, w, h, t, H) {
    const bg = x.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, w * 0.7);
    bg.addColorStop(0, hsl(250 + H, 50, 18)); bg.addColorStop(1, hsl(250 + H, 60, 5));
    x.fillStyle = bg; x.fillRect(0, 0, w, h);
    const n = 48, bw = w / n;
    for (let i = 0; i < n; i++) {
      const v = 0.15 + 0.85 * Math.abs(Math.sin(i * 0.37 + t * 3.1) * Math.cos(i * 0.11 - t * 1.7));
      x.fillStyle = hsl(180 + H + i * 3, 90, 55, 0.85); x.fillRect(i * bw + 1, h - v * h * 0.45, bw - 2, v * h * 0.45);
    }
    x.save(); x.translate(w / 2, h * 0.42); x.lineWidth = 3; x.strokeStyle = hsl(300 + H, 100, 70); x.shadowColor = hsl(300 + H, 100, 60); x.shadowBlur = 20;
    x.beginPath();
    for (let a = 0; a <= 128; a++) { const ang = a / 128 * TAU; const r = h * 0.2 + Math.sin(ang * 6 + t * 4) * h * 0.025 + Math.sin(ang * 13 - t * 6) * h * 0.012; x.lineTo(Math.cos(ang) * r, Math.sin(ang) * r); }
    x.closePath(); x.stroke(); x.restore();
    x.fillStyle = hsl(40 + H, 100, 70); x.beginPath(); x.arc(w / 2, h * 0.42, h * 0.06 + Math.sin(t * 6) * h * 0.01, 0, TAU); x.fill();
  },
  // Space: warp stars and a ringed planet.
  voyage(x, w, h, t, H) {
    x.fillStyle = hsl(230 + H, 60, 4); x.fillRect(0, 0, w, h);
    const r = rng(7); x.lineCap = 'round';
    for (let i = 0; i < 160; i++) {
      const a = r() * TAU, d0 = r(), d = ((d0 + t * 0.25) % 1) ** 2, rr = d * w * 0.8;
      const px = w / 2 + Math.cos(a) * rr, py = h / 2 + Math.sin(a) * rr;
      x.strokeStyle = hsl(200 + H + r() * 60, 80, 85, Math.min(1, d * 3)); x.lineWidth = 1 + d * 2.5;
      x.beginPath(); x.moveTo(px, py); x.lineTo(px - Math.cos(a) * d * 30, py - Math.sin(a) * d * 30); x.stroke();
    }
    const px = w * 0.7, py = h * 0.55, pr = h * 0.22;
    const g = x.createRadialGradient(px - pr * 0.4, py - pr * 0.4, pr * 0.1, px, py, pr);
    g.addColorStop(0, hsl(20 + H, 90, 65)); g.addColorStop(1, hsl(340 + H, 70, 25));
    x.fillStyle = g; x.beginPath(); x.arc(px, py, pr, 0, TAU); x.fill();
    x.strokeStyle = hsl(40 + H, 80, 75, 0.8); x.lineWidth = pr * 0.08;
    x.beginPath(); x.ellipse(px, py, pr * 1.7, pr * 0.35, -0.3 + Math.sin(t) * 0.03, 0, TAU); x.stroke();
  },
  // Generative painting: a sky gradient, hills and brush strokes that build up over time.
  paint(x, w, h, t, H) {
    const sky = x.createLinearGradient(0, 0, 0, h);
    sky.addColorStop(0, hsl(210 + H, 60, 55)); sky.addColorStop(0.55, hsl(30 + H, 85, 70)); sky.addColorStop(1, hsl(15 + H, 60, 40));
    x.fillStyle = sky; x.fillRect(0, 0, w, h);
    const r = rng(42); const count = Math.floor(40 + t * 60);
    for (let i = 0; i < count; i++) {
      const y = r() * h, len = w * (0.05 + r() * 0.2), sx = r() * w;
      x.strokeStyle = hsl((y / h) * 60 + 200 + H + r() * 40, 50 + r() * 30, 40 + (1 - y / h) * 35, 0.35); x.lineWidth = 2 + r() * h * 0.03; x.lineCap = 'round';
      x.beginPath(); x.moveTo(sx, y); x.quadraticCurveTo(sx + len / 2, y - r() * 20, sx + len, y + (r() - 0.5) * 10); x.stroke();
    }
    for (let k = 0; k < 3; k++) {
      x.fillStyle = hsl(150 + H + k * 15, 30, 30 - k * 8);
      x.beginPath(); x.moveTo(0, h);
      for (let i = 0; i <= 20; i++) x.lineTo(i * w / 20, h * (0.62 + k * 0.1) - Math.sin(i * 0.8 + k * 2) * h * 0.06 - (i % 4 === 2 ? h * 0.08 : 0));
      x.lineTo(w, h); x.fill();
    }
    const bx = w * (0.2 + 0.6 * ((t * 0.25) % 1)), by = h * 0.3 + Math.sin(t * 3) * h * 0.1;
    x.fillStyle = hsl(30, 40, 85); x.save(); x.translate(bx, by); x.rotate(0.7); x.fillRect(-4, 0, 8, h * 0.3); x.fillStyle = hsl(20 + H, 70, 45); x.fillRect(-6, -h * 0.05, 12, h * 0.06); x.restore();
  },
  // Top-down arena: field, moving units, minimap and score HUD.
  arena(x, w, h, t, H) {
    x.fillStyle = hsl(150 + H, 25, 18); x.fillRect(0, 0, w, h);
    x.strokeStyle = hsl(150 + H, 25, 28); x.lineWidth = 1;
    for (let i = 0; i < w; i += 32) { x.beginPath(); x.moveTo(i, 0); x.lineTo(i, h); x.stroke(); }
    for (let i = 0; i < h; i += 32) { x.beginPath(); x.moveTo(0, i); x.lineTo(w, i); x.stroke(); }
    x.strokeStyle = hsl(150 + H, 30, 40); x.lineWidth = 3; x.beginPath(); x.arc(w / 2, h / 2, h * 0.22, 0, TAU); x.stroke();
    x.beginPath(); x.moveTo(w / 2, 0); x.lineTo(w / 2, h); x.stroke();
    for (let i = 0; i < 10; i++) {
      const team = i % 2, a = t * (0.6 + i * 0.07) + i;
      const ux = w / 2 + Math.cos(a) * w * (0.15 + i * 0.025) * (team ? 1 : -1), uy = h / 2 + Math.sin(a * 1.3) * h * 0.32;
      x.fillStyle = team ? hsl(200 + H, 90, 60) : hsl(10 + H, 90, 60); x.beginPath(); x.arc(ux, uy, h * 0.025, 0, TAU); x.fill();
      x.strokeStyle = '#ffffffaa'; x.lineWidth = 2; x.beginPath(); x.moveTo(ux, uy); x.lineTo(ux + Math.cos(a + 1.5) * h * 0.05, uy + Math.sin(a + 1.5) * h * 0.05); x.stroke();
    }
    const m = h * 0.28; x.fillStyle = '#000000aa'; x.fillRect(w - m - 10, h - m - 10, m, m);
    x.strokeStyle = '#ffffff66'; x.strokeRect(w - m - 10, h - m - 10, m, m);
    for (let i = 0; i < 6; i++) { x.fillStyle = i % 2 ? hsl(200 + H, 90, 60) : hsl(10 + H, 90, 60); x.fillRect(w - m - 10 + m * (0.5 + Math.sin(t + i) * 0.4), h - m - 10 + m * (0.5 + Math.cos(t * 1.2 + i * 2) * 0.4), 4, 4); }
    x.fillStyle = '#000000aa'; x.fillRect(w / 2 - 70, 8, 140, 30);
    x.fillStyle = '#fff'; x.font = 'bold 18px system-ui, sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle';
    x.fillText('3  ' + String(Math.floor(9 - (t % 9))).padStart(2, '0') + ':' + String(59 - Math.floor((t * 7) % 60)).padStart(2, '0') + '  2', w / 2, 23);
  },
  // Vertical: rotating colour swirl.
  swirl(x, w, h, t, H) {
    x.fillStyle = hsl(30 + H, 40, 12); x.fillRect(0, 0, w, h);
    x.save(); x.translate(w / 2, h / 2);
    for (let i = 0; i < 26; i++) {
      x.rotate(t * 0.4 + i * 0.02);
      x.strokeStyle = hsl(25 + H + i * 6, 60, 75 - i * 1.5, 0.9); x.lineWidth = w * 0.03;
      x.beginPath(); x.arc(0, 0, w * 0.04 + i * w * 0.015, i * 0.5 + t * 2, i * 0.5 + t * 2 + Math.PI * 1.3); x.stroke();
    }
    x.restore();
  },
  // Vertical: a bouncing ball over a sunset with a trail.
  bounce(x, w, h, t, H) {
    const sky = x.createLinearGradient(0, 0, 0, h);
    sky.addColorStop(0, hsl(260 + H, 60, 25)); sky.addColorStop(0.6, hsl(20 + H, 90, 60)); sky.addColorStop(1, hsl(40 + H, 90, 70));
    x.fillStyle = sky; x.fillRect(0, 0, w, h);
    x.fillStyle = hsl(260 + H, 40, 12); x.fillRect(0, h * 0.85, w, h * 0.15);
    for (let k = 8; k >= 0; k--) {
      const tt = t - k * 0.04, p = Math.abs(Math.sin(tt * 2.2));
      const bx = w * 0.5 + Math.sin(tt * 1.1) * w * 0.3, by = h * 0.85 - w * 0.08 - p * h * 0.5;
      x.fillStyle = hsl(330 + H, 90, 60, k ? 0.12 : 1); x.beginPath(); x.arc(bx, by, w * 0.08, 0, TAU); x.fill();
    }
  },
};

const canvas = document.getElementById('c'), ctx = canvas.getContext('2d');
const caption = (text, w, h) => {
  if (!text) return;
  const size = Math.round(h * 0.15);
  ctx.font = '900 ' + size + 'px "Arial Black", Impact, system-ui, sans-serif'; ctx.textAlign = 'left'; ctx.textBaseline = 'bottom';
  ctx.lineJoin = 'round'; ctx.lineWidth = size * 0.16; ctx.strokeStyle = '#000';
  const x = w * 0.05, y = h * 0.9; ctx.strokeText(text, x, y); ctx.fillStyle = '#fff'; ctx.fillText(text, x, y);
};
const blobToB64 = (blob) => new Promise((resolve) => { const r = new FileReader(); r.onload = () => resolve(String(r.result).split(',')[1]); r.readAsDataURL(blob); });

window.still = async (scene, H, w, h, t, text) => {
  canvas.width = w; canvas.height = h; scenes[scene](ctx, w, h, t, H); caption(text, w, h);
  return blobToB64(await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.82)));
};
window.clip = (scene, H, w, h, seconds, bps) => new Promise((resolve) => {
  canvas.width = w; canvas.height = h; scenes[scene](ctx, w, h, 0, H);
  const rec = new MediaRecorder(canvas.captureStream(30), { mimeType: 'video/mp4;codecs=avc1.42E01E', videoBitsPerSecond: bps });
  const chunks = []; rec.ondataavailable = (e) => e.data.size && chunks.push(e.data);
  rec.onstop = async () => resolve(await blobToB64(new Blob(chunks, { type: 'video/mp4' })));
  const start = performance.now();
  const frame = () => { const t = (performance.now() - start) / 1000; scenes[scene](ctx, w, h, t, H); if (t < seconds) requestAnimationFrame(frame); else rec.stop(); };
  rec.start(); requestAnimationFrame(frame);
});
</script></body></html>`;

const browser = await chromium.launch();
const tab = await browser.newPage();
await tab.setContent(page);
let total = 0;
const save = (name, b64) => { const buf = Buffer.from(b64, 'base64'); writeFileSync(join(out, name), buf); total += buf.length; console.log(`${name} ${(buf.length / 1024).toFixed(0)} KB`); };
for (const [name, scene, hue, w, h, seconds, bps] of clips) {
    save(`${name}.mp4`, await tab.evaluate(([s, H, W, Ht, sec, b]) => window.clip(s, H, W, Ht, sec, b), [scene, hue, w, h, seconds, bps]));
    // The poster: a frame of the same scene.
    save(`${name}.jpg`, await tab.evaluate(([s, H, W, Ht]) => window.still(s, H, W, Ht, 1.5, ''), [scene, hue, w, h]));
}
for (const [name, scene, hue, w, h, t, text] of stills) {
    save(`${name}.jpg`, await tab.evaluate(([s, H, W, Ht, tt, tx]) => window.still(s, H, W, Ht, tt, tx), [scene, hue, w, h, t, text]));
}
await browser.close();
console.log(`total ${(total / 1024 / 1024).toFixed(2)} MB in ${out}`);
