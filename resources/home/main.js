import { createHouse } from './house.js';

const $ = id => document.getElementById(id), rooms = [...document.querySelectorAll('[data-room]')], names = rooms.map(r => r.dataset.room);
const PHASE = { sent: () => 'La demande part du téléphone.', door: () => 'La porte s’ouvre.', work: n => `${n} : la pièce s’allume.`, reply: () => 'La réponse repart.', answer: () => 'La réponse est arrivée.', rest: () => 'Touchez une pièce pour lui envoyer une demande.' };
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
let active = 0, playing = !calm, still = calm, house = null, timer = 0;

const button = (text, click) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = text; b.onclick = click; $('rooms').append(b); return b; };
const buttons = names.map((name, i) => button(name, () => choose(i)));
const next = () => (active + 1) % names.length;
const pause = button('', () => { playing = !playing; still = false; label(); clearTimeout(timer); if (playing) choose(next()); });
const label = () => { pause.textContent = playing ? 'Mettre en pause' : 'Animer'; };
pause.className = 'pause';

function choose(i) {
  active = i;
  buttons.forEach((b, k) => b.setAttribute('aria-pressed', k === i));
  rooms.forEach((r, k) => { r.hidden = k !== i; });
  clearTimeout(timer);
  if (!house) return;
  if (still) house.hold(i); else house.send(i);
  if (playing) timer = setTimeout(auto, house.duration);
}
function auto() { if (document.hidden) timer = setTimeout(auto, 1500); else choose(next()); }
function showPicture() { clearTimeout(timer); house = null; playing = false; pause.hidden = true; $('house').classList.remove('is-live'); $('status').textContent = ''; }

label();
try {
  house = createHouse($('canvas'), { names, onRoom: choose, onPhone: () => choose(next()), onPhase: (phase, i) => { $('status').textContent = PHASE[phase](names[i]); } });
  $('canvas').addEventListener('webglcontextlost', showPicture);
  $('house').classList.add('is-live');
} catch { showPicture(); }
choose(0);
addEventListener('keydown', e => { const n = Number(e.key); if (n >= 1 && n <= names.length && !e.repeat && !e.ctrlKey && !e.metaKey && !e.altKey) choose(n - 1); });
