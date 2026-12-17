/* «Este ou este?» (#este, musitu.pt/este): descobrir os teus músicos escolhendo entre dois, ronda a ronda.
   - Primeiras rondas: os mais conhecidos de géneros diferentes (data/ordem.json, notoriedade).
   - Depois: músicos parecidos com os que escolheste (data/generos.json, como os «Músicos parecidos» da página do músico),
     com uma ronda sim, uma não, um género ainda por provar, para não ficar preso num só.
   - «Os dois» e «Não conheço nenhum».
   - As escolhas são «gostos», guardados à parte neste aparelho (localStorage musitu-gostos): servem para sugerir músicos
     e aparecem em «Os meus», mas NÃO são seguir. No fim tudo vem desmarcado; só segue quem a pessoa marcar.
   Lê o estado de app.js por window.MU; app.js chama Este.vista() quando se abre #este. Nada sai do navegador além do «seguir». */
{
const U = window.MU;
const $ = id => document.getElementById(id);
const e = s => U.esc(s);
const RONDAS = 10, MAX_PARES = 24;
let G = null, O = null, P = [];   // géneros, ordem por notoriedade, candidatos
let j = null;                       // o jogo em curso

const prepara = () => Promise.all([U.generosJ(), U.carregaOrd()]).then(([g, o]) => {
  if (P.length) return; G = g || {}; O = o || {};
  P = Object.keys(G.a || {}).filter(s => U.A[s] && !U.A[s].fim && (O[s]?.[0] || 0) >= 12);
});
const gs = s => [G.a[s], ...(G.m?.[s] || [])].filter(Boolean);
const fama = s => (O[s]?.[0] || 0) / 88;
const temFoto = s => !!(U.A[s].fp || U.A[s].img);
const nomeG = s => (G.f || {})[G.a[s]] || "";

/* o quanto s se parece com os já escolhidos (as mesmas contas dos «Músicos parecidos») */
function parece(s, base) {
  if (!base.length) return 0;
  const os = gs(s), ter = U.norm(U.A[s].terra || ""); let t = 0, mesmaTerra = false;
  for (const c of base) {
    const ms = gs(c); let p = 0;
    if (os[0] === ms[0]) p += 3; else if (os.includes(ms[0]) || ms.includes(os[0])) p += 2;
    p += os.slice(1).filter(x => ms.slice(1).includes(x)).length;
    if (p && ter && U.norm(U.A[c].terra || "") === ter) mesmaTerra = true;
    t += p;
  }
  return t / Math.sqrt(base.length) + (mesmaTerra ? 1.5 : 0);
}
const gostos = () => U.le("gostos", []).filter(a => U.A[a]);
const guardaGostos = () => U.guarda("gostos", [...new Set([...j.antes, ...j.esc])]);
const base = () => [...new Set([...j.esc, ...j.antes, ...U.seg].filter(a => U.A[a] && G.a?.[a]))];
const livre = s => !j.vistos.has(s) && !U.segue(s) && !j.antes.includes(s);
function pontos(s, b) {
  return parece(s, b) + fama(s) * 4 + (j.gosto[G.a[s]] || 0) + (U.proximas(s).length ? 1 : 0) + (temFoto(s) ? 0.8 : 0) + Math.random() * 0.8;
}
/* um dos mais conhecidos de um género (entre os 12 primeiros ainda por mostrar, de preferência com fotografia) */
function famoso(g, fora) {
  const l = P.filter(s => G.a[s] === g && livre(s) && s !== fora).sort((x, y) => fama(y) + temFoto(y) * 0.15 - fama(x) - temFoto(x) * 0.15).slice(0, 12);
  return l.length ? l[Math.floor(Math.random() * Math.min(l.length, 6))] : null;
}
/* géneros por provar: os que têm músicos conhecidos, os maiores primeiro, baralhados um pouco */
function proximoGenero(fora) {
  const conta = {}; for (const s of P) if (fama(s) > 0.35) conta[G.a[s]] = (conta[G.a[s]] || 0) + 1;
  const l = Object.keys(conta).filter(g => conta[g] >= 2 && g !== fora && !j.provados.has(g)).sort((x, y) => conta[y] * (0.6 + Math.random()) - conta[x] * (0.6 + Math.random()));
  const g = l[0] || Object.keys(conta).filter(g => g !== fora)[Math.floor(Math.random() * 8)] || "pop";
  j.provados.add(g); return g;
}
function explorar(fora) {
  for (let i = 0; i < 6; i++) { const g = proximoGenero(fora ? G.a[fora] : ""); const s = famoso(g, fora); if (s) return s; }
  return P.filter(livre).sort((x, y) => fama(y) - fama(x))[0] || null;
}
function par() {
  const b = base();
  if (j.pares >= MAX_PARES) return null;
  // no início (ou depois de «não conheço nenhum»): dois conhecidos de géneros diferentes
  if (!b.length || j.ronda < 2 || j.saltou) { j.saltou = false; const x = explorar(null); const y = x && explorar(x); return x && y ? [x, y] : null; }
  const l = P.filter(livre).map(s => [s, pontos(s, b)]).sort((x, y) => y[1] - x[1]);
  if (!l.length) return null;
  const x = l[0][0];
  // ronda par: dois parecidos (de preferência de géneros diferentes); ronda ímpar: um parecido e um género novo
  const y = j.ronda % 2 ? explorar(x) : (l.slice(1, 8).find(([s]) => G.a[s] !== G.a[x]) || l[1] || [])[0];
  return y ? (Math.random() < 0.5 ? [x, y] : [y, x]) : null;
}

/* ---------- desenhar ---------- */
const sub = s => { const n = U.proximas(s).length; return [nomeG(s), U.A[s].terra, n ? `${n} ${n === 1 ? "concerto marcado" : "concertos marcados"}` : ""].filter(Boolean).join(" · "); };
const cartaoE = (s, lado) => `<button class="este-c" data-este="${e(s)}" aria-label="Prefiro ${e(U.A[s].n)}">
  <span class="ft">${U.retrato(s)}</span><b>${e(U.A[s].n)}</b><small>${e(sub(s))}</small><kbd aria-hidden="true">${lado}</kbd></button>`;

function inicio(guardar) {
  j = {ronda: 0, pares: 0, esc: [], vistos: new Set(), gosto: {}, provados: new Set(), saltou: false, atual: null, hist: [], antes: gostos(), ...(guardar || {})};
  ronda();
}
function ronda() {
  if (!$("v-este")) return;
  if (j.ronda >= RONDAS) return fim();
  const p = par(); if (!p) return fim();
  j.pares++; for (const s of p) j.vistos.add(s);
  desenha(p);
}
function desenha(p) {
  const el = $("v-este"); j.atual = p;
  el.innerHTML = `<div class="ficha este">
    <div class="este-cab"><h1>Este ou este?</h1><p class="meta">${j.ronda + 1} de ${RONDAS}${j.esc.length ? ` · escolheste ${j.esc.length}` : ""}</p></div>
    <div class="este-barra" aria-hidden="true"><i style="width:${(j.ronda / RONDAS) * 100}%"></i></div>
    <div class="este-par">${cartaoE(p[0], "←")}<span class="este-ou" aria-hidden="true">ou</span>${cartaoE(p[1], "→")}</div>
    <div class="este-mais"><button class="btn" data-este-acao="dois">Os dois</button><button class="btn" data-este-acao="nenhum">Não conheço nenhum</button></div>
    <div class="este-mais">${j.hist.length ? `<button class="ic" data-este-acao="voltar">Voltar atrás</button>` : ""}${j.esc.length >= 3 ? `<button class="ic" data-este-acao="fim">Já chega, ver os meus</button>` : ""}</div></div>`;
}
function escolher(quais) {
  const [x, y] = j.atual;
  j.hist.push({esc: j.esc.slice(), gosto: {...j.gosto}, ronda: j.ronda, par: j.atual});
  for (const s of quais) { if (!j.esc.includes(s)) j.esc.push(s); j.gosto[G.a[s]] = (j.gosto[G.a[s]] || 0) + 1; }
  for (const s of [x, y].filter(s => !quais.includes(s))) j.gosto[G.a[s]] = (j.gosto[G.a[s]] || 0) - 0.5;
  if (quais.length) j.ronda++; else j.saltou = true;
  guardaGostos(); ronda();
}
function voltar() {
  const h = j.hist.pop(); if (!h) return;
  Object.assign(j, {esc: h.esc, gosto: h.gosto, ronda: h.ronda, saltou: false}); guardaGostos();
  desenha(h.par);
}

function fim() {
  const el = $("v-este"); if (!el) return; j.atual = null;
  const b = base(), ja = new Set([...j.esc, ...U.seg]);
  const recs = b.length ? P.filter(s => !ja.has(s)).map(s => [s, parece(s, b) + fama(s) * 3 + (U.proximas(s).length ? 1.5 : 0) + (temFoto(s) ? 0.5 : 0)]).sort((x, y) => y[1] - x[1]).slice(0, 12).map(x => x[0]) : [];
  j.marca = new Set();  // nada marcado: seguir é uma escolha à parte
  const toque = s => `<button class="tu-c${j.marca.has(s) || U.segue(s) ? " on" : ""}" data-este-t="${e(s)}" aria-pressed="${j.marca.has(s) || U.segue(s)}"${U.segue(s) ? " disabled" : ""}><span class="ft">${U.retrato(s)}</span><b>${e(U.A[s].n)}</b></button>`;
  el.innerHTML = `<div class="ficha este este-fim">
    <div class="este-cab"><h1>${j.esc.length ? "Os teus gostos" : "Não escolheste nenhum"}</h1>
    <p class="meta">${j.esc.length ? "Ficam guardados neste aparelho, em «Os meus», e servem para te mostrarmos músicos parecidos. Seguir é outra coisa: marca só quem queres seguir, para veres os concertos e receberes avisos das datas novas." : "Experimenta outra vez: aparecem outros."}</p></div>
    ${j.esc.length ? `<h2>Escolheste ${j.esc.length === 1 ? "1 músico" : j.esc.length + " músicos"}</h2><div class="tu-esc">${j.esc.map(toque).join("")}</div>` : ""}
    ${recs.length ? `<h2>Também te podem agradar</h2><div class="tu-esc">${recs.map(toque).join("")}</div>` : ""}
    <div class="botoes">${j.esc.length || recs.length ? `<button class="btn pri" data-este-acao="seguir" id="este-seg"></button>` : ""}<button class="btn" data-este-acao="outra">Mais 10 rondas</button>${j.esc.length ? `<a class="btn" href="#seguidos">Ver os meus</a>` : ""}</div></div>`;
  contaSeg();
}
function contaSeg() { const b = $("este-seg"); if (!b) return; const n = j.marca.size; b.disabled = !n; b.textContent = n ? `Seguir ${n === 1 ? "1 músico" : n + " músicos"}` : "Marca quem queres seguir"; }
/* seguir vários de uma vez (como em tu.js: sem voltar a desenhar a página a cada um) */
function seguirTodos() {
  const l = [...j.marca].filter(s => U.A[s] && !U.segue(s)); if (!l.length) return;
  for (const a of l) {
    U.seg.push(a);
    fetch("seguir.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({a, id: U.meuId(), on: 1, dist: U.distLocal(), conc: U.st.local?.conc || ""})}).catch(() => {});
    U.sincAvisos({a, on: 1}); U.pushPedir({acao: "seguir", a, on: 1});
  }
  U.guarda("seguidos", U.seg);
  U.aviso(`A seguir ${l.length === 1 ? U.A[l[0]].n : l.length + " músicos"}`);
  location.hash = "seguidos";
}

/* ---------- ligações ---------- */
document.addEventListener("click", ev => {
  if (!j || $("v-este")?.hidden) return;
  const c = ev.target.closest("[data-este]"); if (c) return escolher([c.dataset.este]);
  const t = ev.target.closest("[data-este-t]");
  if (t && !t.disabled) { const s = t.dataset.esteT, on = !j.marca.has(s); if (on) j.marca.add(s); else j.marca.delete(s); t.classList.toggle("on", on); t.setAttribute("aria-pressed", on); contaSeg(); return; }
  const a = ev.target.closest("[data-este-acao]")?.dataset.esteAcao; if (!a) return;
  if (a === "dois") escolher(j.atual.slice());
  else if (a === "nenhum") escolher([]);
  else if (a === "voltar") voltar();
  else if (a === "fim") fim();
  else if (a === "seguir") seguirTodos();
  else if (a === "outra") inicio({vistos: j.vistos, gosto: j.gosto, provados: j.provados});
});
document.addEventListener("keydown", ev => {
  if (!j?.atual || $("v-este")?.hidden || !document.querySelector(".este-par") || ev.target.closest("input,textarea,select")) return;
  if (ev.key === "ArrowLeft") { ev.preventDefault(); escolher([j.atual[0]]); } else if (ev.key === "ArrowRight") { ev.preventDefault(); escolher([j.atual[1]]); }
});

/* entrada na página inicial: só para quem ainda segue poucos músicos */
function convite(n = 0) {
  const g = $("v-generos"); if (!g || g.querySelector("#este-ini") || U.seg.filter(a => U.A[a]).length >= 5) return;
  const ini = g.querySelector(".ini"); if (!ini) { if (n < 40) setTimeout(() => convite(n + 1), 150); return; }
  ini.insertAdjacentHTML("beforebegin", `<a class="este-ini" id="este-ini" href="#este"><b>Este ou este?</b><span>Descobre os teus músicos em dez escolhas</span><svg><use href="#i-seta"/></svg></a>`);
}

window.Este = {
  gostos,
  vista(v) {
    if (v === "generos") return convite();
    if (v !== "este") return;
    const el = $("v-este"); if (!el) return;
    if (j?.atual && el.querySelector(".este")) return;  // volta a #este a meio do jogo: continua
    el.innerHTML = `<div class="carrega" role="status" aria-label="A carregar"><i></i><i></i><i></i></div>`;
    prepara().then(() => { if (location.hash.slice(1).split("?")[0] === "este") inicio(); });
  }
};
if (U.C.length) { const h = location.hash.slice(1).split("?")[0]; window.Este.vista(h === "este" ? "este" : !h || h === "inicio" ? "generos" : ""); }
}
