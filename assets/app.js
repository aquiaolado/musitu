{
/* ---------- utilitários ---------- */
const $ = id => document.getElementById(id);
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const M = ["jan","fev","mar","abr","mai","jun","jul","ago","set","out","nov","dez"], MM = ["janeiro","fevereiro","março","abril","maio","junho","julho","agosto","setembro","outubro","novembro","dezembro"];
const W = ["dom","seg","ter","qua","qui","sex","sáb"], WW = ["domingo","segunda","terça","quarta","quinta","sexta","sábado"];
const iso = d => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,"0")}-${String(d.getDate()).padStart(2,"0")}`;
const pd = s => { const [a,b,c] = s.split("-").map(Number); return new Date(a, b-1, c); };
const norm = s => String(s || "").normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();
const hv = (a, b) => { const r = Math.PI/180, x = Math.sin((b[0]-a[0])*r/2)**2 + Math.cos(a[0]*r)*Math.cos(b[0]*r)*Math.sin((b[1]-a[1])*r/2)**2; return 12742*Math.asin(Math.sqrt(x)); };
const hoje0 = () => { const h = new Date(); return new Date(h.getFullYear(), h.getMonth(), h.getDate()); };
const somar = n => { const h = hoje0(); return iso(new Date(h.getFullYear(), h.getMonth(), h.getDate() + n)); };
const LAB = {web:"Site oficial", ig:"Instagram", fb:"Facebook", yt:"YouTube", sp:"Spotify", bc:"Bandcamp", loja:"Loja e merch", pat:"Patreon ou apoio mensal"};
const URL0 = {web:x=>x, ig:x=>`https://www.instagram.com/${x}/`, fb:x=>`https://www.facebook.com/${x}`, yt:x=>`https://www.youtube.com/channel/${x}`, sp:x=>`https://open.spotify.com/artist/${x}`, bc:x=>`https://${x}.bandcamp.com/`, loja:x=>x, pat:x=>x};
const URL_ = new Proxy(URL0, {get: (o, k) => x => /^https?:/.test(x) ? x : o[k](x)});
const CORES = ["#111111","#2b2b30","#ff3b30","#0b7d4b","#45454d","#b3261e"];
const av = (n, g) => { const h = [...n].reduce((a, c) => a * 31 + c.charCodeAt(0) >>> 0, 7); const ini = n.replace(/[^\p{L}\p{N} ]/gu, "").split(/\s+/).filter(Boolean).slice(0, 2).map(p => p[0]).join("").toUpperCase() || "♪"; return `<span class="av${g ? " g" : ""}" style="background:${CORES[h % CORES.length]}" aria-hidden="true">${esc(ini)}</span>`; };
const CARTAZ = ["#111111", "#ff3b30", "#26262b", "#0b7d4b", "#1c1c1f", "#d92b20"];
const hash = t => [...String(t)].reduce((a, c) => a * 31 + c.charCodeAt(0) >>> 0, 7);
const FOTO = a => A[a]?.fp ? `foto.php?a=${encodeURIComponent(a)}&v=${encodeURIComponent(A[a].fp.quando || "")}` : A[a]?.img ? `https://commons.wikimedia.org/wiki/Special:FilePath/${A[a].img}?width=500` : "";
/* fotografia do músico (Wikimedia Commons); se falhar, ficam as iniciais */
const retrato = (a, n) => { const u = FOTO(a), sub = av(n || A[a]?.n || "?"); return u ? `<img src="${esc(u)}" alt="" loading="lazy" data-av="${esc(sub)}" onerror="this.outerHTML=this.dataset.av">` : sub; };
/* imagem de um concerto: a do cartaz original, senão a fotografia do primeiro músico */
const imgC = c => c.i || (c.ar || []).map(FOTO).find(Boolean) || "";
const semImg = (c, t) => `<div class="sem" style="background:${CARTAZ[hash(c.n) % CARTAZ.length]}"${t ? " hidden" : ""}></div>`;
const capaC = c => { const u = imgC(c); return (u ? `<img src="${esc(u)}" alt="" loading="lazy" onerror="this.nextElementSibling.hidden=false;this.remove()">` : "") + semImg(c, u); };
const unicos = r => { const v = new Set(); return r.filter(x => !v.has(x.c) && v.add(x.c)); };
const guarda = (k, v) => { try { localStorage.setItem("musitu-" + k, JSON.stringify(v)); } catch (e) {} };
const le = (k, v) => { try { return JSON.parse(localStorage.getItem("musitu-" + k)) ?? v; } catch (e) { return v; } };
function aviso(t) { const d = document.createElement("div"); d.className = "aviso"; d.textContent = t; document.body.append(d); setTimeout(() => d.remove(), 2600); }

/* ---------- estado ---------- */
let C = [], S = {}, A = {}, AL = {}, porArt = {}, porSala = {}, CATS = {}, mapas = {}, dias = 10, limArt = 120;
const st = Object.assign({quando: "7", gratis: false, estilo: "", local: null}, le("filtros", {}));
if (/^\d{4}-/.test(st.quando) && st.quando < somar(0)) st.quando = "7";
let seg = le("seguidos", []);
const segue = a => seg.includes(a);
function alternar(a) {
  seg = segue(a) ? seg.filter(x => x !== a) : [...seg, a]; guarda("seguidos", seg); aviso(segue(a) ? `A seguir ${A[a].n}` : `Deixaste de seguir ${A[a].n}`);
  fetch("seguir.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({a, id: meuId(), on: segue(a) ? 1 : 0, dist: distLocal(), conc: st.local?.conc || ""})}).catch(() => {});
  sincAvisos({a, on: segue(a) ? 1 : 0}); pushPedir({acao: "seguir", a, on: segue(a) ? 1 : 0});
  rota();
}
/* identificador anónimo deste navegador, só para não contar a mesma pessoa duas vezes */
function meuId() { let i = le("id", ""); if (!i) { i = Array.from(crypto.getRandomValues(new Uint8Array(12)), b => b.toString(16).padStart(2, "0")).join(""); guarda("id", i); } return i; }
function distLocal() {
  const L = st.local; if (!L) return ""; if (L.dist) return L.dist;
  let m = null, md = 1e9; for (const s of Object.values(S)) if (s.lat && s.dist) { const d = hv([L.lat, L.lon], [s.lat, s.lon]); if (d < md) { md = d; m = s.dist; } } return m || "";
}
let LIG = null, LIGOK = false;  // ligações dos músicos (carregaLig, mais abaixo)
let ED = {}, ARQ = null, PORMB = {}, PORQ = {}, EU = {email: "", artistas: []};
fetch("entrar.php?quem", {cache: "no-store"}).then(r => r.json()).then(r => { EU = r; if (EU.email && C.length && location.hash.startsWith("#a-")) rota(); }).catch(() => {});
function entrar(a) {
  const d = document.createElement("dialog");
  d.innerHTML = `<form method="dialog"><h2>Entrar</h2><p class="meta">Escreve o email que usaste quando atualizaste a página de ${esc(A[a].n)}. Enviamos-te um link para entrares, sem palavra-passe.</p>
  <label>Email<input name="email" type="email" required autocomplete="email"></label><input name="website" class="armadilha" tabindex="-1" autocomplete="off">
  <div class="acoes"><button class="btn pri" value="ok">Enviar link</button><button class="btn" value="x" formnovalidate>Cancelar</button></div></form>`;
  document.body.append(d); d.showModal(); d.addEventListener("close", () => d.remove());
  d.querySelector("form").addEventListener("submit", ev => {
    if (ev.submitter?.value !== "ok") return; ev.preventDefault(); const f = new FormData(ev.target);
    fetch("entrar.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({email: f.get("email"), artista: a, website: f.get("website")})}).then(r => r.json())
      .then(() => { ev.target.innerHTML = `<h2>Vê o teu email</h2><p>Se esse email já estiver associado a ${esc(A[a].n)}, recebes um link para entrar dentro de minutos (vê também no spam). Se for a primeira vez, usa «Editar esta página»: depois da primeira aprovação já podes entrar.</p><div class="acoes"><button class="btn pri" value="x">Fechar</button></div>`; });
  });
}
const copiar = (t, msg) => navigator.clipboard?.writeText(t).then(() => aviso(msg || "Copiado"), () => prompt("Copia:", t));
const guardaFiltros = () => guarda("filtros", {quando: st.quando, gratis: st.gratis, estilo: st.estilo, local: st.local});

/* ---------- filtros ---------- */
function janela(q = st.quando) {
  switch (q) {
    case "hoje": return [somar(0), somar(0)];
    case "amanha": return [somar(1), somar(1)];
    case "fds": { const w = hoje0().getDay(); if (w === 0) return [somar(0), somar(0)]; if (w >= 5) return [somar(0), somar(7 - w)]; return [somar(5 - w), somar(7 - w)]; }  // sexta a domingo
    case "mes": { const h = hoje0(); return [somar(0), iso(new Date(h.getFullYear(), h.getMonth() + 1, 0))]; }
    case "7": return [somar(0), somar(6)];
    case "30": return [somar(0), somar(30)];
    default: return /^\d{4}-\d\d-\d\d$/.test(q) ? [q, q] : [somar(0), "9999"];
  }
}
function filtrar(o = st) {
  const [de, ate] = janela(o.quando), L = st.local, out = [];
  for (const c of C) {
    const s = S[c.l]; if (!s) continue;
    if (o.gratis && !c.g) continue;
    if (o.estilo && !c.c.includes(o.estilo)) continue;
    let dist = null;
    if (L && L.lat != null) { if (!s.lat) continue; dist = hv([L.lat, L.lon], [s.lat, s.lon]); if (dist > L.km) continue; }
    else if (L && L.conc) { if (s.conc !== L.conc) continue; }
    else if (L && L.dist && s.dist !== L.dist) continue;
    for (const d of c.d) if (d >= de && d <= ate) out.push({c, s, d, dist});
  }
  // hora como número («2h» antes de «21h»); sem hora no fim
  const k = h => { const m = /^(\d{1,2})h(\d{2})?/.exec(h || ""); return m ? m[1].padStart(2, "0") + (m[2] || "00") : "99"; };
  return out.sort((a, b) => a.d.localeCompare(b.d) || k(a.c.h).localeCompare(k(b.c.h)));
}

/* ---------- bilhete ---------- */
// preço mais barato: «15 a 30 €» → «desde 15 €»; «12 €» fica; texto sem números fica como vem
function preco(c) {
  if (c.g) return "Entrada livre";
  const p = String(c.p || "").trim(); if (!p || /^desde /i.test(p)) return p;
  if (!/€|eur/i.test(p) || p.length > 40) return p;
  const ns = [...p.replace(/\d{1,2}\/\d{1,2}(\/\d{2,4})?|\d{1,2}\.\d{1,2}\.\d{2,4}/g, " ").matchAll(/\d+(?:[.,]\d{1,2})?/g)].map(m => parseFloat(m[0].replace(",", "."))).filter(n => n > 0 && n < 9999);
  if (!ns.length) return p;
  const lo = Math.min(...ns), t = (Number.isInteger(lo) ? String(lo) : lo.toFixed(2).replace(".", ",")) + " €";
  return ns.some(n => n > lo) ? "desde " + t : t;
}
// «Esgotado» ou «Últimos bilhetes», só quando a bilheteira o diz
const estadoB = c => c.g ? "" : c.b === "esgotado" ? `<span class="tag esg">Esgotado</span>` : c.b === "ultimos" ? `<span class="tag esg">Últimos bilhetes</span>` : "";
// cancelado/adiado (dito pela fonte ou pelo próprio músico) e data mudada entre recolhas (scripts/seguimento.py)
const estadoX = c => c.x === "cancelado" ? `<span class="tag canc">Cancelado</span>` : c.x === "adiado" ? `<span class="tag canc">Adiado</span>` : c.dm?.length ? `<span class="tag canc">Data mudada</span>` : "";
const eraA = c => c.dm?.length && !c.x ? `Antes estava marcado para ${c.dm.map(y => { const z = pd(y); return `${z.getDate()} ${M[z.getMonth()]}`; }).join(", ")}` : "";
function confirmado(c) {
  if (!c.vf) return "";
  const z = pd(c.vf), dif = Math.round((hoje0() - z) / 864e5);
  return `Confirmado na fonte ${dif <= 0 ? "hoje" : dif === 1 ? "ontem" : `a ${z.getDate()} de ${MM[z.getMonth()]}`}`;
}
function rotuloDia(d) { const x = pd(d), dif = Math.round((x - hoje0()) / 864e5); return dif === 0 ? "Hoje" : dif === 1 ? "Amanhã" : WW[x.getDay()]; }
function bilhete({c, s, d, dist}, semData) {
  const link = c.u || s.web || (c.pg ? `https://lagenda.pt/e/${c.pg}.html` : "");
  const arts = (c.ar || []).filter(a => A[a]).slice(0, 6);
  const x = pd(d), mh = /^(\d{1,2}h(\d{2})?)/.exec(c.h || ""), hr = mh ? mh[1] : "", nota = c.h && c.h !== hr ? c.h : "";
  const u = imgC(c);
  return `<article class="t${c.x ? " canc" : ""}" data-l="${esc(c.l)}">
  <div class="hora">${semData ? `${x.getDate()} ${M[x.getMonth()]}<small>${W[x.getDay()]}${hr ? " · " + esc(hr) : ""}</small>` : (hr ? esc(hr) : "—")}</div>
  <a class="foto" href="#e-${esc(c.id)}" tabindex="-1" aria-hidden="true">${u ? `<img src="${esc(u)}" alt="" loading="lazy" data-av="${esc(av(c.n))}" onerror="this.outerHTML=this.dataset.av">` : av(c.n)}</a>
  <div><h3><a href="#e-${esc(c.id)}">${esc(c.n)}</a></h3>${c.s && c.s !== c.n ? `<div class="meta">${esc(c.s)}</div>` : ""}${nota ? `<div class="meta">${esc(nota)}</div>` : ""}${eraA(c) ? `<div class="meta">${esc(eraA(c))}</div>` : ""}
  <a class="sala" href="#s-${esc(c.l)}"><svg><use href="#i-pin"/></svg>${esc(s.n)}${s.c && s.c !== s.n ? ", " + esc(s.c) : ""}${dist != null ? ` · ${dist < 1 ? "<1" : Math.round(dist)} km` : ""}</a>
  <div class="linha2">
    ${estadoX(c)}${estadoB(c)}<span class="tag ${c.g ? "livre" : ""}">${esc(preco(c) || "Preço por confirmar")}</span>
    ${arts.map(a => `<a class="art ${segue(a) ? "seg" : ""}" href="#a-${esc(a)}">${segue(a) ? `<svg><use href="#i-cor"/></svg>` : ""}${esc(A[a].n)}</a>`).join("")}
    <span class="acoes-t">
      <button class="ic" data-cal="${esc(c.l)}|${esc(d)}|${esc(c.n)}" title="Adicionar ao calendário" aria-label="Adicionar ao calendário"><svg><use href="#i-cal"/></svg></button>
      <button class="ic" data-part="${esc(c.n)}|${esc(d)}|${esc(s.n)}|${esc(link)}" title="Partilhar" aria-label="Partilhar"><svg><use href="#i-part"/></svg></button>
      ${link ? `<a class="ic" href="${esc(link)}" target="_blank" rel="noopener">Bilhetes e info</a>` : ""}
    </span>
  </div>${c.f ? `<div class="meta">via ${esc(c.f)}</div>` : ""}</div></article>`;
}
function porDias(r, maxDias) {
  const g = []; let cur = null;
  for (const x of r) { if (!cur || cur.d !== x.d) { if (g.length === maxDias) break; cur = {d: x.d, l: []}; g.push(cur); } cur.l.push(x); }
  return g;
}

/* ---------- peças ---------- */
const cartao = (a, sub) => `<a class="cart" href="#a-${esc(a)}"><div class="ft">${retrato(a)}</div><b>${esc(A[a].n)}</b><span>${esc(sub)}</span></a>`;
function cartaz({c, s, d, dist}) {
  const x = pd(d), on = (c.ar || []).some(segue);
  const mh = /^(\d{1,2}h(\d{2})?)/.exec(c.h || "");
  return `<a class="cartaz" href="#e-${esc(c.id)}"><div class="img">${capaC(c)}</div>
  <p class="quando">${rotuloDia(d)}, ${x.getDate()} ${M[x.getMonth()]}${mh ? " · " + esc(mh[1]) : ""}</p>
  <h3${c.x ? ` class="riscado"` : ""}>${esc(c.n)}</h3>${on ? `<p class="q">Segues este músico</p>` : ""}
  <p>${esc(s.n)}${s.c && s.c !== s.n ? " · " + esc(s.c) : ""}${dist != null ? ` · ${dist < 1 ? "<1" : Math.round(dist)} km` : ""}</p>
  <p class="${c.g ? "gr" : ""}">${c.x || c.dm?.length ? `<b class="esg">${c.x === "cancelado" ? "Cancelado" : c.x === "adiado" ? "Adiado" : "Data mudada"}</b> · ` : ""}${c.b === "esgotado" && !c.g ? `<b class="esg">Esgotado</b> · ` : c.b === "ultimos" && !c.g ? `<b class="esg">Últimos bilhetes</b> · ` : ""}${esc(preco(c))}</p></a>`;
}
const bloco = (t, sub, r, mais) => r.length ? `<section class="bloco"><div class="bloco-cab"><div><h2>${t}</h2>${sub ? `<p>${sub}</p>` : ""}</div>${mais || ""}</div><div class="fila">${r.map(cartaz).join("")}</div></section>` : "";
const verTudo = (q, t = "Ver tudo") => `<a href="#agenda" data-q="${q}">${t}<svg><use href="#i-seta"/></svg></a>`;

/* ---------- entrada ---------- */
function zona() { const L = st.local; return !L ? "Portugal" : L.lat != null ? (L.nome || "perto de ti") : L.conc || L.dist; }
function inicio() {
  const base = o => filtrar(Object.assign({quando: "30", gratis: false, estilo: ""}, o));
  const hoje = base({quando: "hoje"}), fds = base({quando: "fds"}), sem = base({quando: "7"}), gr = base({quando: "30", gratis: true}), mes = base({});
  // destaque: primeiro os que têm imagem e os dos músicos que segues
  const dest = unicos(sem).sort((a, b) => ((b.c.ar || []).some(segue) - (a.c.ar || []).some(segue)) || (!!imgC(b.c) - !!imgC(a.c)) || a.d.localeCompare(b.d)).slice(0, 16)
    .sort((a, b) => a.d.localeCompare(b.d));
  const nv0 = C.reduce((m, c) => c.nv && c.nv < m ? c.nv : m, "9"), mostrados = new Set(dest.map(x => x.c));
  const novos = unicos(mes).filter(x => x.c.nv && x.c.nv > nv0 && !mostrados.has(x.c)).sort((a, b) => b.c.nv.localeCompare(a.c.nv) || a.d.localeCompare(b.d)).slice(0, 14);
  const salas = Object.entries(mes.reduce((o, x) => { (o[x.c.l] ||= {n: 0, dist: x.dist}).n++; return o; }, {})).sort((a, b) => b[1].n - a[1].n).slice(0, 6);
  const meusA = seg.filter(a => A[a]).map(a => [a, proximas(a)[0]]).sort((x, y) => (x[1]?.d || "9").localeCompare(y[1]?.d || "9"));
  const conta = (n, um, v) => `<b>${n}</b> ${n === 1 ? um : v}`;
  $("v-inicio").innerHTML = `<section class="hero"><small>Ao vivo em</small><h1><button data-acao="local" title="Mudar de zona">${esc(zona())}</button></h1>
  <div class="perguntas">
    <a href="#agenda" data-q="hoje">Quem toca hoje? ${hoje.length ? conta(hoje.length, "concerto", "concertos") : ""}</a>
    <a href="#agenda" data-q="fds">Este fim de semana ${fds.length ? conta(fds.length, "concerto", "concertos") : ""}</a>
    <a href="#agenda" data-q="gratis">Grátis ${gr.length ? conta(unicos(gr).length, "concerto", "concertos") : ""}</a>
    <a href="#mapa" data-q="7">Ver no mapa</a>
  </div></section>
  ${meusA.length ? `<section class="bloco"><div class="bloco-cab"><h2>Os teus músicos</h2><a href="#seguidos">Todos<svg><use href="#i-seta"/></svg></a></div><div class="fila retratos">${meusA.map(([a, p]) => cartao(a, p ? `${rotuloDia(p.d)} · ${p.s.c || p.s.n}` : "Sem datas marcadas")).join("")}</div></section>` : ""}
  ${bloco("Esta semana", st.local ? `Perto de ${esc(zona())}` : "Em todo o país", dest, `<a href="#semana">Ver a semana<svg><use href="#i-seta"/></svg></a>`)}
  ${bloco("Este fim de semana", "", unicos(fds).slice(0, 16), verTudo("fds"))}
  ${bloco("Entrada livre", "Nos próximos 30 dias", unicos(gr).slice(0, 16), verTudo("gratis"))}
  ${bloco("Acabados de anunciar", "", novos, "")}
  ${salas.length ? `<section class="bloco" id="salas"><div class="bloco-cab"><div><h2>Salas ${st.local ? "perto de ti" : "com mais concertos"}</h2><p>Nos próximos 30 dias</p></div></div><div class="salas">${salas.map(([l, o]) => `<a class="sala-c" href="#s-${esc(l)}"><b>${esc(S[l].n)}</b><span>${esc(S[l].c || "")}${o.dist != null ? ` · ${Math.round(o.dist)} km` : ""}</span><span>${o.n} ${o.n === 1 ? "concerto" : "concertos"}</span></a>`).join("")}</div></section>` : ""}
  ${meusA.length ? "" : `<div class="convite"><div><h2>Segue os teus músicos</h2><p>Carrega em «Seguir» na página de quem gostas de ouvir. Os concertos deles passam a aparecer aqui primeiro.</p></div><a class="btn pri" href="#artistas">Encontrar músicos</a></div>`}
  ${mes.length ? "" : `<div class="vazio" style="margin-top:28px">Não encontrámos concertos nos próximos 30 dias nesta zona.<br><button class="btn pri" data-acao="local">Mudar de zona</button></div>`}`;
}

/* ---------- página do concerto ---------- */
function evento(id) {
  const c = C.find(x => x.id === id), s = c && S[c.l]; if (!s) { location.hash = "agenda"; return; }
  const h = somar(0), d = c.d.find(x => x >= h) || c.d[c.d.length - 1], x = pd(d);
  const mh = /^(\d{1,2}h(\d{2})?)/.exec(c.h || ""), hr = mh ? mh[1] : "";
  const link = c.u || (c.pg ? `https://lagenda.pt/e/${c.pg}.html` : "") || s.web || "";
  const arts = (c.ar || []).filter(a => A[a]);
  const L = st.local, dist = L && L.lat != null && s.lat ? hv([L.lat, L.lon], [s.lat, s.lon]) : null;
  const futuro = (lista, n) => unicos(lista.flatMap(k => k.d.filter(y => y >= h).map(y => ({c: k, s: S[k.l], d: y, dist: null}))).filter(y => y.s && y.c !== c).sort((a, b) => a.d.localeCompare(b.d))).slice(0, n);
  const mesmaSala = futuro(porSala[c.l] || [], 12);
  const lim = somar(30), parecidos = futuro(C.filter(k => k.l !== c.l && S[k.l]?.dist === s.dist && k.c.some(t => t !== "musica" && c.c.includes(t)) && k.d.some(y => y >= h && y <= lim)), 12);
  const outras = c.d.filter(y => y >= h && y !== d);
  $("v-evento").innerHTML = `<div class="ficha" style="max-width:1100px"><a class="volta" href="#agenda">← Agenda</a>
  <div class="ev-topo"><div class="img">${capaC(c)}</div><div>
    <div class="ev-quando">${WW[x.getDay()]}, ${x.getDate()} de ${MM[x.getMonth()]}${hr ? " · " + esc(hr) : ""}</div>
    <h1${c.x ? ` class="riscado"` : ""}>${esc(c.n)}</h1>
    <div class="ev-onde"><a class="sala" href="#s-${esc(c.l)}"><svg><use href="#i-pin"/></svg>${esc(s.n)}${s.c && s.c !== s.n ? ", " + esc(s.c) : ""}</a>${dist != null ? ` · ${Math.round(dist)} km` : ""}</div>
    ${estadoX(c)}${estadoB(c)}<span class="tag ${c.g ? "livre" : ""}">${esc(preco(c) || "Preço por confirmar")}</span>
    ${c.x ? `<p class="meta">${c.x === "cancelado" ? "Este concerto foi cancelado" : "Este concerto foi adiado"}, segundo ${esc(c.xq || c.f || "a fonte")}.</p>` : ""}${eraA(c) ? `<p class="meta">${esc(eraA(c))}. Confirma a nova data na fonte.</p>` : ""}
    <div class="botoes" style="margin-top:16px">${link ? `<a class="btn palco" href="${esc(link)}" target="_blank" rel="noopener">${c.g ? "Mais informação" : "Bilhetes e informação"}</a>` : ""}
      <button class="btn" data-cal="${esc(c.l)}|${esc(d)}|${esc(c.n)}"><svg><use href="#i-cal"/></svg>Lembrar-me</button>
      <button class="btn" data-part="${esc(c.n)}|${esc(d)}|${esc(s.n)}|${esc(location.origin + "/concerto/" + c.id)}"><svg><use href="#i-part"/></svg>Partilhar</button></div>
    ${c.s && c.s !== c.n ? `<p class="bio">${esc(c.s)}</p>` : ""}${c.h && c.h !== hr ? `<p class="meta">${esc(c.h)}</p>` : ""}
    ${outras.length ? `<p class="meta">Também ${outras.slice(0, 6).map(y => { const z = pd(y); return `${W[z.getDay()]} ${z.getDate()} ${M[z.getMonth()]}`; }).join(", ")}${outras.length > 6 ? "…" : ""}</p>` : ""}
    ${arts.length ? `<h2>Quem toca</h2><div class="fila retratos">${arts.map(a => cartao(a, segue(a) ? "A seguir" : proximas(a).length + " " + (proximas(a).length === 1 ? "concerto" : "concertos"))).join("")}</div>` : ""}
    ${c.f || c.pg ? `<p class="meta">Fonte: ${esc(c.f || "Lagenda")}${confirmado(c) ? " · " + confirmado(c) : ""}</p>` : ""}
  </div></div>
  ${mesmaSala.length ? `<section class="bloco"><div class="bloco-cab"><h2>Mais em ${esc(s.n)}</h2><a href="#s-${esc(c.l)}">A sala<svg><use href="#i-seta"/></svg></a></div><div class="fila">${mesmaSala.map(cartaz).join("")}</div></section>` : ""}
  ${bloco("Também te pode interessar", `Do mesmo estilo, ${s.dist ? "no distrito de " + esc(s.dist) : "por perto"}`, parecidos, "")}</div>`;
}

/* ---------- agenda ---------- */
function meus() {
  const lista = seg.filter(a => A[a]);
  if (!lista.length) return `<div class="convite"><h2>Segue os teus músicos</h2><p>Procura quem gostas de ouvir e carrega em «Seguir». Os concertos deles aparecem aqui primeiro.</p><a class="btn" href="#artistas">Encontrar músicos</a></div>`;
  const cards = lista.map(a => [a, proximas(a)[0]]).sort((x, y) => (x[1]?.d || "9").localeCompare(y[1]?.d || "9"));
  return `<section class="meus"><h2>Os teus músicos</h2><div class="fila retratos">${cards.map(([a, p]) => cartao(a, p ? `${rotuloDia(p.d)}, ${pd(p.d).getDate()} ${M[pd(p.d).getMonth()]}` : "Sem datas marcadas")).join("")}</div></section>`;
}
function agenda() {
  $("meus").innerHTML = meus();
  const r = filtrar(), g = porDias(r, dias), nSalas = new Set(r.map(x => x.c.l)).size;
  $("c-agenda").textContent = r.length ? `${r.length} ${r.length === 1 ? "concerto" : "concertos"} em ${nSalas} ${nSalas === 1 ? "sala" : "salas"}${st.local ? " · " + textoLocal() : ""}` : "";
  $("l-agenda").innerHTML = r.length ? g.map(({d, l}) => { const x = pd(d); return `<section class="dia"><h2><b>${rotuloDia(d)}</b>${x.getDate()} de ${MM[x.getMonth()]}<em>${l.length} ${l.length === 1 ? "concerto" : "concertos"}</em></h2>${l.map(y => bilhete(y)).join("")}</section>`; }).join("")
    : `<div class="vazio">Não encontrámos concertos com estes filtros.<br><button class="btn pri" data-acao="alargar">Ver todas as datas</button> ${st.local ? `<button class="btn" data-acao="local">Mudar de zona</button>` : ""}</div>`;
  const total = new Set(r.map(x => x.d)).size;
  $("mais").hidden = total <= dias;
  if (matchMedia("(min-width:1100px)").matches) desenhaMapa("mapa1", r);
}

/* ---------- mapa ---------- */
// o Leaflet (mapas) só se carrega quando aparece o primeiro mapa: não atrasa a abertura do site
let LF = null;
const leaflet = () => LF ||= new Promise((ok, falha) => {
  for (const h of ["https://unpkg.com/leaflet@1.9.4/dist/leaflet.css", "https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css"]) document.head.append(Object.assign(document.createElement("link"), {rel: "stylesheet", href: h}));
  const js = src => new Promise((y, n) => document.head.append(Object.assign(document.createElement("script"), {src, onload: y, onerror: n})));
  js("https://unpkg.com/leaflet@1.9.4/dist/leaflet.js").then(() => js("https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js").catch(() => {})).then(ok, e => { LF = null; falha(e); });
});
function desenhaMapa(id, r) {
  if (!window.L) { if (!$(id).querySelector(".leaflet-container, .carrega")) $(id).innerHTML = `<div class="carrega" role="status" aria-label="A carregar o mapa"><i></i><i></i><i></i></div>`;
    leaflet().then(() => { $(id).innerHTML = ""; desenhaMapa(id, r); }, () => { $(id).innerHTML = `<div class="vazio">O mapa não carregou. Verifica a ligação à internet.</div>`; }); return; }
  let m = mapas[id];
  if (!m) {
    m = mapas[id] = {mapa: L.map(id, {scrollWheelZoom: id === "mapa2"}).setView([39.7, -8.0], 7)};
    L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {maxZoom: 19, attribution: "© OpenStreetMap"}).addTo(m.mapa);
  }
  m.mapa.invalidateSize();
  if (m.camada) m.camada.remove();
  m.camada = (L.markerClusterGroup ? L.markerClusterGroup({showCoverageOnHover: false, maxClusterRadius: 45,
    iconCreateFunction: cl => { const n = cl.getAllChildMarkers().reduce((a, k) => a + (k.options.n || 1), 0), t = Math.min(52, 30 + Math.sqrt(n) * 4);
      return L.divIcon({className: "", html: `<div class="pin grupo" style="width:${t}px;height:${t}px">${n}</div>`, iconSize: [t, t]}); }}) : L.layerGroup()).addTo(m.mapa);
  const grupos = {}; for (const x of r) (grupos[x.c.l] ||= []).push(x);
  const pts = [];
  for (const [l, g] of Object.entries(grupos)) {
    const s = S[l]; if (!s.lat) continue;
    const n = g.length, tam = Math.min(46, 24 + Math.sqrt(n) * 6), livre = g.every(x => x.c.g);
    const ic = L.divIcon({className: "", html: `<div class="pin${livre ? " livre" : ""}" style="width:${tam}px;height:${tam}px">${n}</div>`, iconSize: [tam, tam], iconAnchor: [tam/2, tam/2]});
    const html = `<div class="pop"><b>${esc(s.n)}</b>${esc(s.c || "")}<ul>${g.slice(0, 12).map(x => { const d = pd(x.d); return `<li>${W[d.getDay()]} ${d.getDate()} ${M[d.getMonth()]}${x.c.h ? " · " + esc(x.c.h) : ""} — ${esc(x.c.n)}</li>`; }).join("")}</ul>${n > 12 ? `e mais ${n - 12}… ` : ""}<a href="#s-${esc(l)}">Ver a sala</a></div>`;
    L.marker([s.lat, s.lon], {icon: ic, title: s.n, n}).bindPopup(html, {maxWidth: 300}).addTo(m.camada);
    pts.push([s.lat, s.lon]);
  }
  const Lc = st.local;
  if (Lc && Lc.lat != null) L.marker([Lc.lat, Lc.lon], {icon: L.divIcon({className: "", html: `<div class="eu"></div>`, iconSize: [16, 16]}), interactive: false}).addTo(m.camada);
  const enquadrar = () => { m.mapa.invalidateSize();
    if (Lc && Lc.lat != null) m.mapa.setView([Lc.lat, Lc.lon], Lc.km <= 10 ? 12 : Lc.km <= 25 ? 10 : Lc.km <= 50 ? 9 : 8);
    else if (Lc && pts.length) m.mapa.fitBounds(pts, {padding: [30, 30], maxZoom: 12});
    else m.mapa.setView([39.7, -8.0], innerWidth < 600 ? 6 : 7); };
  enquadrar(); setTimeout(enquadrar, 250);
}
function vistaMapa() { const r = filtrar(); $("c-mapa").textContent = `${r.length} concertos em ${new Set(r.map(x => x.c.l)).size} salas · toca num círculo para ver o que há`; desenhaMapa("mapa2", r); }

/* ---------- músicos ---------- */
function proximas(a) {
  const h = somar(0);
  return (porArt[a] || []).map(c => ({c, s: S[c.l], d: c.d.find(x => x >= h), dist: null})).filter(x => x.d && x.s).sort((x, y) => x.d.localeCompare(y.d));
}
/* lista de músicos: por omissão os mais conhecidos (data/ordem.json, scripts/ordem.py); outras ordens à escolha */
let ORD = null, ordemArt = le("ordem-art", "con");
let ORD_MES = null;
const carregaOrd = () => ORD ||= fetch("data/ordem.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({})).then(x => { ORD_MES = x.mes || null; return x.o || {}; });
function artistas() {
  carregaOrd().then(O => {
    const so = $("so-datas").checked, modo = ordemArt, n = {};
    const base = Object.keys(A).filter(k => { n[k] = proximas(k).length; return !so || n[k]; });
    const l = Indice.ordenar(base, modo, A, O), fmt = x => x.toLocaleString("pt-PT");
    $("o-art").innerHTML = Indice.botoes(modo);
    const txt = {con: "os mais conhecidos primeiro", conc: "com mais concertos registados no Musitu", km: "com mais quilómetros entre concertos seguidos", ant: "os mais antigos ainda no ativo (ano de formação ou de nascimento)", az: "por ordem alfabética"}[modo];
    $("c-art").textContent = `${fmt(l.length)} músicos e bandas, ${txt}.`;
    let ult = "";
    $("l-art").innerHTML = l.slice(0, limArt).map(k => {
      const v = A[k], x = O[k] || [], c = n[k];
      let cab = "";
      if (modo === "az") { const le = (norm(v.n).replace(/[^a-z0-9]/g, "") || "#")[0], L = /[a-z]/.test(le) ? le.toUpperCase() : "#"; if (L !== ult) cab = `<h2 class="letra">${L}</h2>`; ult = L; }
      const sub = modo === "conc" ? `${fmt(x[1])} ${x[1] === 1 ? "concerto" : "concertos"} registados` : modo === "km" ? `${fmt(x[2])} km entre concertos` : modo === "ant" ? (x[4] === "n" ? `Nasceu em ${x[3]}` : `Desde ${x[3]}`) + (v.fim ? " · Histórico" : "")
        : c ? `${c} ${c === 1 ? "concerto" : "concertos"}` : v.fim ? "Histórico" : "Sem datas marcadas";
      return cab + cartao(k, (segue(k) ? "A seguir · " : "") + sub);
    }).join("");
    $("mais-art").hidden = l.length <= limArt;
  });
}
/* rankings para partilhar: #top (e #top-conc, #top-km, #top-con, #top-ant para ir direto a um) */
function rankings(h) {
  carregaOrd().then(O => {
    const R = (ORD_MES || {}), mesN = R.m ? MM[+R.m.slice(5) - 1] : "", fmt = x => x.toLocaleString("pt-PT");
    const con = Object.keys(A).filter(s => O[s]).sort((x, y) => O[y][0] - O[x][0]).slice(0, 20).map(s => [s, ""]);
    const ant = Object.keys(A).filter(s => O[s]?.[3] >= (O[s][4] === "n" ? 1926 : 1900) && !A[s].fim).sort((x, y) => O[x][3] - O[y][3] || O[y][0] - O[x][0]).slice(0, 20).map(s => [s, (O[s][4] === "n" ? "nasceu em " : "desde ") + O[s][3]]);
    const listas = [
      ["conc", `Quem mais tocou em ${mesN}`, "Concertos registados no Musitu este mês.", (R.conc || []).filter(x => A[x[0]]).map(([s, n]) => [s, `${n} concertos`])],
      ["km", `Quem mais viajou em ${mesN}`, "Quilómetros entre concertos seguidos, este mês.", (R.km || []).filter(x => A[x[0]]).map(([s, k]) => [s, `${fmt(k)} km`])],
      ["con", "Os mais conhecidos", "Pela Wikipédia, Wikidata, MusicBrainz, discos e concertos.", con],
      ["ant", "Há mais tempo na estrada", "Ainda no ativo, pelo ano de formação ou de nascimento.", ant]].filter(l => l[3].length >= 3);
    $("v-top").innerHTML = `<div class="ficha tops"><a class="volta" href="#artistas">← Músicos</a><h1>Rankings</h1>
      ${listas.map(([k, t, sub, l]) => `<section id="top-${k}" class="top"><div class="top-cab"><div><h2>${esc(t)}</h2><p>${esc(sub)}</p></div><button class="btn txt" data-top="${k}" data-t="${esc(t)}">Partilhar</button></div>
        <ol>${l.map(([s, v]) => `<li><a href="#a-${esc(s)}">${esc(A[s].n)}</a>${v ? `<span>${esc(v)}</span>` : ""}</li>`).join("")}</ol></section>`).join("")}</div>`;
    for (const b of $("v-top").querySelectorAll("[data-top]")) b.onclick = () => partilhar(b.dataset.t + " · Musitu", null, null, `${location.origin}/#top-${b.dataset.top}`);
    const alvo = h.startsWith("top-") && document.getElementById(h); if (alvo) alvo.scrollIntoView(); else scrollTo(0, 0);
  });
}
function ficha(a) {
  const v = A[a]; if (!v) { location.hash = "artistas"; return; }
  if (!LIGOK) carregaLig().then(() => { if (location.hash.slice(1).split("?")[0] === "a-" + a) ficha(a); });
  const p = proximas(a), on = segue(a), prox = p.find(x => !x.c.x) || p[0];
  const links = ["web", "ig", "fb"].filter(k => v[k]).map(k => `<a href="${esc(URL_[k](v[k]))}" target="_blank" rel="noopener">${LAB[k]}</a>`).join("");
  $("v-artista").innerHTML = `<div class="ficha"><a class="volta" href="#artistas">← Músicos</a>
  <div class="capa"><div><div class="ft">${retrato(a)}</div>${v.fp ? `<div class="credito">Fotografia${v.fp.autor ? ": " + esc(v.fp.autor) : ""} · enviada pelo próprio projeto</div>` : v.img ? `<div class="credito">Fotografia: <a href="https://commons.wikimedia.org/wiki/File:${esc(v.img)}" target="_blank" rel="noopener">Wikimedia Commons</a></div>` : ""}</div>
  <div><h1>${esc(v.n)}${ED[a]?.verificado ? `<span class="verif" title="Página gerida pelo próprio projeto"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg>Verificado</span>` : ""}</h1>${v.fim ? `<p class="meta">Já não está em atividade. Fica aqui pela história e pela música que deixou.</p>` : p.length ? `<p class="meta">${p.length} ${p.length === 1 ? "concerto marcado" : "concertos marcados"}</p>` : ""}</div></div>
  ${v.bio ? `<p class="bio">${esc(v.bio)}</p>` : `<div id="wbio"></div>`}
  ${v.terra ? `<p class="meta">De <a href="#t-${esc(slugT(v.terra))}">${esc(v.terra)}</a></p>` : ""}<p class="meta" id="idade"></p><p class="meta" id="factos"></p>
  ${ED[a]?.editado && !ED[a]?.verificado ? `<p class="selo">✓ Página atualizada pelo próprio projeto · ${pd(ED[a].editado).getDate()} ${M[pd(ED[a].editado).getMonth()]} ${pd(ED[a].editado).getFullYear()}</p>` : ""}
  <div class="botoes"><button class="btn ${on ? "on" : "pri"}" data-seg="${esc(a)}"><svg><use href="#i-cor"/></svg>${on ? "A seguir" : "Seguir"}</button>
  ${v.fim ? "" : `${pushPossivel() && !(le("push", "") && on) ? `<button class="btn" data-acao="push-${esc(a)}"><svg><use href="#i-sino"/></svg>Notificar-me</button>` : ""}<button class="btn" data-acao="email-${esc(a)}"><svg><use href="#i-sino"/></svg>Avisa-me por email</button>`}
  <button class="btn" data-part="${esc(v.n)} no Musitu||| ${esc(location.origin + "/" + a)}"><svg><use href="#i-part"/></svg>Partilhar</button></div>
  <p class="meta" id="segs"></p>
  ${contratoHTML(a)}
  ${links ? `<div class="links">${links}</div>` : ""}
  <section id="ouvir"></section><section id="lanc"></section>
  ${prox ? `<a class="prox" href="#e-${esc(prox.c.id)}"><div class="d"><b>${pd(prox.d).getDate()}</b><span>${M[pd(prox.d).getMonth()]}</span></div><div><small>Próximo concerto · ${rotuloDia(prox.d)}</small><strong>${esc(prox.c.n)}</strong>${esc(prox.s.n)}${prox.s.c ? ", " + esc(prox.s.c) : ""}</div></a>` : ""}
  ${v.fim ? "" : `<h2>${p.length ? `Todos os concertos (${p.length})` : "Sem concertos marcados"}</h2>
  ${p.map(x => bilhete(x, true)).join("") || `<div class="vazio">Quando houver datas novas aparecem aqui.${on ? "" : " Segue para as veres primeiro na tua agenda."}</div>`}`}
  <div id="fest"></div><div id="hist"></div><div id="fotos"></div><div id="arq"></div><div id="mbz"></div><div id="parec"></div>
  ${v.fim ? "" : `<section class="leva"><h2>Leva esta agenda contigo</h2>
    <div class="leva-g"><div><b>No telemóvel</b><p>Subscreve e os concertos novos aparecem sozinhos no teu calendário.</p><a class="btn" href="webcal://${location.host}/agenda.php?a=${esc(a)}&f=ics">Subscrever calendário</a></div>
    <div><b>No site da banda</b><p>Cola este código no teu site: a agenda fica sempre atualizada, sem fazeres nada.</p><button class="btn" data-acao="widget-${esc(a)}">Copiar código</button> <a class="ic" href="agenda.php?a=${esc(a)}&f=html" target="_blank" rel="noopener">Ver</a></div>
    <div><b>Endereço curto</b><p>Para a biografia do Instagram ou um cartaz.</p><button class="btn" data-acao="curto-${esc(a)}">${esc(location.host)}/${esc(a)}</button></div></div></section>
  <section class="leva"><h2>És deste projeto?</h2>${EU.artistas.includes(a) ? `<p class="selo">Estás a gerir esta página (${esc(EU.email)}). As alterações entram logo. <a href="painel.php?a=${esc(a)}">Abrir o painel</a> (seguidores, visitas e pôr concertos) · <a href="entrar.php?sair">Sair</a></p>` : ED[a]?.verificado ? `<p class="meta">Esta página é gerida pelo próprio projeto. Se fazes parte dele, <a href="#" data-acao="entrar-${esc(a)}">entra com o teu email</a>.</p>` : `<p class="meta">Diz-nos que esta página é tua: depois de confirmarmos, ganha o selo «Verificado» e passas a geri-la sozinho, sem esperar por aprovação. Já tiveste uma alteração aprovada? <a href="#" data-acao="entrar-${esc(a)}">Entra com o teu email</a>.</p>`}
    <div class="botoes">${EU.artistas.includes(a) ? "" : `<button class="btn pri" id="bminha">Esta página é minha</button>`}<button class="btn${EU.artistas.includes(a) ? " pri" : ""}" data-acao="data-${esc(a)}">Acrescentar um concerto</button><button class="btn" id="bedit">Editar esta página</button><button class="btn" onclick="print()">Dossier de imprensa (imprimir ou PDF)</button></div></section>`}
  ${v.fim ? `<p class="credito" style="margin-top:40px">Algo errado nesta página? <a href="#" id="bedit">Corrigir</a></p>` : ""}</div>`;
  Promise.all([fetch("seguir.php?a=" + encodeURIComponent(a)).then(r => r.json()).catch(() => ({})), fetch("vistas.php?a=" + encodeURIComponent(a)).then(r => r.json()).catch(() => ({}))]).then(([r, w]) => {
    const t = [r.n ? `${r.n} ${r.n === 1 ? "pessoa segue" : "pessoas seguem"}${r.zonas?.length ? " · sobretudo em " + r.zonas.slice(0, 3).map(z => z[0]).join(", ") : ""}` : "", w.mes > 1 ? `${w.mes} visitas este mês` : ""].filter(Boolean).join(" · ");
    if (t && $("segs")) $("segs").textContent = t; });
  if (!ficha.contou?.[a]) { (ficha.contou ||= {})[a] = 1; fetch("vistas.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({a})}).catch(() => {}); }
  historia(a);
  if (!v.bio && v.wp) fetch("https://pt.wikipedia.org/api/rest_v1/page/summary/" + encodeURIComponent(v.wp.replace(/ /g, "_"))).then(r => r.ok ? r.json() : null).then(w => {
    if (!w?.extract || !$("wbio") || $("wbio").childElementCount || location.hash !== "#a-" + a) return;
    $("wbio").innerHTML = `<p class="bio">${esc(w.extract.length > 700 ? w.extract.slice(0, 680).replace(/\s\S*$/, "") + "…" : w.extract)}</p><p class="credito">Texto da <a href="${esc(w.content_urls?.desktop?.page || "https://pt.wikipedia.org/wiki/" + encodeURIComponent(v.wp))}" target="_blank" rel="noopener">Wikipédia</a> (CC BY-SA). O próprio projeto pode substituí-lo na página.</p>`; }).catch(() => {});
  idade(a); ouvir(a); lancMusico(a); arquivo(a); discos(a); parecidos(a); festivaisDe(a);
  if ($("bedit")) $("bedit").onclick = ev => { ev.preventDefault(); editar(a); };
  if ($("bminha")) $("bminha").onclick = ev => { ev.preventDefault(); reivindicar(a); };
}
function sala(x) {
  const ls = S[x] ? (S[x].ss ? SALAS[S[x].ss] : [x]) : SALAS[x] || [];
  const l = ls.find(k => S[k]?.lat) || ls[0], s = S[l]; if (!s) { location.hash = "agenda"; return; }
  const h = somar(0), r = unicos(ls.flatMap(k => porSala[k] || []).flatMap(c => c.d.filter(d => d >= h).map(d => ({c, s: S[c.l], d, dist: null})))).sort((x, y) => x.d.localeCompare(y.d) || hm(x.c) - hm(y.c));
  const mor = ls.map(k => S[k].mor).find(Boolean) || "", web = ls.map(k => S[k].web).find(Boolean) || "", terra = s.conc || s.c || "";
  const link = s.ss ? `${location.origin}/sala/${s.ss}` : location.href;
  const como = s.lat ? `https://www.google.com/maps/search/?api=1&query=${s.lat},${s.lon}` : `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(s.n + ", " + terra)}`;
  $("v-sala").innerHTML = `<div class="ficha"><a class="volta" href="#agenda">← Agenda</a><div class="cab"><div><h1>${esc(s.n)}</h1><p class="meta">${esc([mor, terra].filter(Boolean).join(", "))}${s.dist && s.dist !== terra ? " · " + esc(s.dist) : ""}</p></div></div>
  <div class="botoes"><a class="btn" href="${esc(como)}" target="_blank" rel="noopener"><svg><use href="#i-pin"/></svg>Como chegar</a>${web ? `<a class="btn" href="${esc(web)}" target="_blank" rel="noopener">Site da sala</a>` : ""}
    <button class="btn" data-part="${esc(s.n)}||${esc(terra)}|${esc(link)}"><svg><use href="#i-part"/></svg>Partilhar</button></div>
  ${s.lat ? `<div id="mapa3" class="mapa mini"></div>` : ""}
  <h2>${r.length ? `Próximos concertos (${r.length})` : "Sem concertos marcados"}</h2>${r.map(x => bilhete(x, true)).join("") || `<div class="vazio">Não temos concertos marcados para esta sala.</div>`}</div>`;
  if (s.lat && !window.L) { const el = $("mapa3"); leaflet().then(() => { if ($("mapa3") === el) mini3(s); }, () => {}); return; }
  if (s.lat) mini3(s);
}
function mini3(s) {
  { if (mapas.mapa3) { mapas.mapa3.remove(); } const m = mapas.mapa3 = L.map("mapa3", {scrollWheelZoom: false, zoomControl: false}).setView([s.lat, s.lon], 15);
    L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {maxZoom: 19, attribution: "© OpenStreetMap"}).addTo(m);
    L.marker([s.lat, s.lon], {icon: L.divIcon({className: "", html: `<div class="pin" style="width:28px;height:28px">♪</div>`, iconSize: [28, 28]})}).addTo(m); }
}
const hm = c => { const m = /(\d{1,2})h(\d{2})?/.exec(c.h || ""); return m ? +m[1] * 60 + +(m[2] || 0) : 9999; };
/* ---------- esta semana em Portugal ---------- */
function semana() {
  const ini = somar(0), fim = somar(6), dist = st.local && st.local.lat == null ? st.local.dist || "" : "";
  const r = unicos(C.flatMap(c => { const d = c.d.find(y => y >= ini && y <= fim), s = S[c.l]; return d && s && (!dist || s.dist === dist) ? [{c, s, d, dist: null}] : []; }))
    .sort((x, y) => x.d.localeCompare(y.d) || (!x.c.ar?.length - !y.c.ar?.length) || hm(x.c) - hm(y.c));
  const dias = porDias(r, 7), a = pd(ini), b = pd(fim);
  const inter = a.getMonth() === b.getMonth() ? `${a.getDate()} a ${b.getDate()} de ${MM[b.getMonth()]}` : `${a.getDate()} de ${MM[a.getMonth()]} a ${b.getDate()} de ${MM[b.getMonth()]}`;
  const terras = new Set(r.map(x => x.s.conc || x.s.c || x.s.n)).size;
  const dists = [...new Set(Object.values(S).map(s => s?.dist).filter(Boolean))].sort((x, y) => x.localeCompare(y, "pt"));
  $("v-semana").innerHTML = `<div class="ficha semana"><h1>Esta semana ${dist ? "em " + esc(dist) : "em Portugal"}</h1>
  <p class="sem-res"><b>${r.length}</b> ${r.length === 1 ? "concerto" : "concertos"} de ${inter}${terras > 1 ? `, em ${terras} terras` : ""}.</p>
  <div class="botoes"><select id="sem-dist" class="btn" aria-label="Distrito"><option value="">Todo o país</option>${dists.map(d => `<option${d === dist ? " selected" : ""}>${esc(d)}</option>`).join("")}</select>
    <button class="btn" data-part="Esta semana ${dist ? "em " + esc(dist) : "em Portugal"}||${r.length} concertos, ${inter}|${location.origin}/semana"><svg><use href="#i-part"/></svg>Partilhar</button></div>
  ${dias.map(g => { const x = pd(g.d); return `<h2 class="sem-dia">${rotuloDia(g.d) === WW[x.getDay()] ? WW[x.getDay()][0].toUpperCase() + WW[x.getDay()].slice(1) : rotuloDia(g.d)}, ${x.getDate()} de ${MM[x.getMonth()]} <small>${g.l.length}</small></h2>${g.l.map(y => bilhete(y)).join("")}`; }).join("")
    || `<div class="vazio">Nada marcado esta semana${dist ? " em " + esc(dist) : ""}.</div>`}<div id="sem-nl"></div></div>`;
  newsletterForm(dist);
  $("sem-dist").onchange = e => { st.local = e.target.value ? {dist: e.target.value, km: 50} : null; guardaFiltros(); atualizarTopo(); semana(); };
}
/* newsletter «Esta semana em Portugal»: só aparece quando o envio já está pronto (newsletter.php?estado) */
let NL = null;
function newsletterForm(dist) {
  const caixa = $("sem-nl"); if (!caixa) return;
  (NL ||= fetch("newsletter.php?estado").then(r => r.json()).catch(() => ({}))).then(e => {
    if (!e.pronta || !$("sem-nl")) return;
    caixa.innerHTML = `<form class="nl"><h2>Recebe a semana por email</h2><p class="meta">Às quintas-feiras, os concertos dos sete dias seguintes${dist ? " no distrito de " + esc(dist) : " em Portugal"}. Só para quem pede; sais num clique.</p>
      <div class="nl-l"><input type="email" name="email" placeholder="O teu email" required aria-label="O teu email"><input name="website" tabindex="-1" autocomplete="off" class="armadilha" aria-hidden="true"><button class="btn pri">Subscrever</button></div><p class="meta" id="nl-msg" role="status"></p></form>`;
    caixa.querySelector("form").onsubmit = ev => { ev.preventDefault(); const f = new FormData(ev.target);
      fetch("newsletter.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({email: f.get("email"), z: dist, website: f.get("website")})}).then(r => r.json())
        .then(r => { if (r.ok) ev.target.innerHTML = r.ja ? `<h2>Já estás inscrito</h2><p class="meta">Recebes a semana às quintas-feiras.</p>` : `<h2>Vê o teu email</h2><p class="meta">Enviámos uma ligação para confirmares (vê também no spam). Sem confirmação não enviamos nada.</p>`; else $("nl-msg").textContent = r.erro || "Não foi possível enviar."; })
        .catch(() => { $("nl-msg").textContent = "Não foi possível enviar."; }); };
  });
}
function seguidos() {
  const lista = seg.filter(a => A[a]);
  if (!lista.length) { $("v-seguidos").innerHTML = `<div class="ficha"><div class="cab"><h1>Os teus músicos</h1></div><div class="vazio">Ainda não segues ninguém. Procura um músico e carrega em «Seguir»: os concertos dele aparecem aqui e no topo da agenda.<br><a class="btn pri" href="#artistas">Encontrar músicos</a></div></div>`; return; }
  const r = lista.flatMap(proximas).sort((x, y) => x.d.localeCompare(y.d));
  $("v-seguidos").innerHTML = `<div class="ficha"><div class="cab"><h1>Os teus músicos</h1></div><div class="grelha">${lista.map(a => cartao(a, `${proximas(a).length || "Sem"} ${proximas(a).length === 1 ? "concerto" : "concertos"}`)).join("")}</div>
  ${convitePush()}
  <div class="convite" style="margin-top:40px"><div><h2>Avisos por email</h2><p>Recebe um email quando algum destes músicos anunciar um concerto.</p></div><button class="btn${pushPossivel() ? "" : " pri"}" data-acao="email-*">Quero receber avisos</button></div>
  <h2>Próximos concertos</h2>${r.map(x => bilhete(x, true)).join("") || `<div class="vazio">Nenhum dos músicos que segues tem concertos marcados por agora.</div>`}</div>`;
}

/* ---------- «Esta página é minha»: o músico pede a página e, confirmado, ganha o selo «Verificado» ---------- */
const carregaGen = () => GEN ||= fetch("data/generos.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({}));
function opcoesGenero(d, a) {
  carregaGen().then(g => { const sel = d.querySelector(".sel-gen"); if (!sel || !g.f) return;
    sel.insertAdjacentHTML("beforeend", Object.entries(g.f).sort((x, y) => x[1].localeCompare(y[1], "pt")).map(([k, n]) => `<option value="${esc(k)}">${esc(n)}${g.a?.[a] === k ? " (atual)" : ""}</option>`).join("")); });
}
function reivindicar(a) {
  const v = A[a], d = document.createElement("dialog"); d.className = "ed";
  d.innerHTML = `<form method="dialog" id="frv"><h2>Esta página é minha</h2>
  <p class="meta">Confirmamos que fazes parte de ${esc(v.n)} e respondemos por email. Depois a página fica com o selo «Verificado» e as tuas alterações entram logo, sem esperar. O teu email não é publicado.</p>
  <label>O teu nome<input name="quem" required></label><label>O teu email<input name="email" type="email" required></label>
  <label>Quem és<select name="papel"><option>Sou do projeto</option><option>Agência ou management</option><option>Editora</option><option>Outro</option></select></label>
  <label>Onde podemos confirmar? (o site, Instagram ou Facebook oficial onde aparece este email, ou outra forma)<input name="prova" placeholder="https://"></label>
  <label>Género principal<select name="genero" class="sel-gen"><option value="">Como está</option></select></label>
  <label>Mensagem para a equipa (opcional)<textarea name="nota" rows="2" maxlength="600"></textarea></label>
  <input name="website" class="armadilha" tabindex="-1" autocomplete="off">
  <p id="rv-msg" class="meta"></p><div class="acoes"><button class="btn pri" value="enviar">Enviar pedido</button><button class="btn" value="cancelar" formnovalidate>Cancelar</button></div></form>`;
  document.body.append(d); d.showModal(); opcoesGenero(d, a);
  d.querySelector("#frv").addEventListener("submit", ev => {
    if (ev.submitter?.value !== "enviar") { d.close(); return; }
    ev.preventDefault();
    const f = new FormData(ev.target);
    const corpo = {artista: a, nome: v.n, quem: f.get("quem"), email: f.get("email"), bio: "", lig: {}, contrato: {}, concertos: [], esconder: [], nota: f.get("nota"),
      genero: f.get("genero") || "", reivindicar: {papel: f.get("papel"), prova: f.get("prova")}, website: f.get("website")};
    $("rv-msg").textContent = "A enviar…";
    fetch("editar.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify(corpo)}).then(r => r.json())
      .then(r => { if (r.ok) ev.target.innerHTML = `<h2>Pedido enviado</h2><p>Vamos confirmar que és de ${esc(v.n)}. Quando estiver confirmado, recebes no teu email um link para entrares e gerires a página (vê também no spam).</p><div class="acoes"><button class="btn pri" value="cancelar">Fechar</button></div>`; else $("rv-msg").textContent = r.erro || "Não foi possível enviar."; })
      .catch(() => { $("rv-msg").textContent = "Não foi possível enviar. Tenta outra vez."; });
  });
  d.addEventListener("close", () => d.remove());
}

/* ---------- editar (músicos) ---------- */
function editar(a) {
  const v = A[a], d = document.createElement("dialog"), pr = proximas(a).slice(0, 20); d.className = "ed";
  const linha = i => `<fieldset class="cl"><legend>Concerto ${i + 1}</legend><input type="date" name="d${i}" aria-label="Data"><input name="h${i}" placeholder="Hora (ex.: 21h30)"><input name="sala${i}" placeholder="Sala ou local"><input name="cidade${i}" placeholder="Terra"><input name="p${i}" placeholder="Preço"><label class="chk"><input type="checkbox" name="g${i}"> Entrada livre</label><input name="u${i}" placeholder="Ligação para bilhetes ou mais informação"></fieldset>`;
  d.innerHTML = `<form method="dialog" id="fed"><h2>Editar a página de ${esc(v.n)}</h2>
  <p class="meta">As alterações são vistas pela equipa do Musitu antes de aparecerem. O email não é publicado.</p>
  <label>O teu nome<input name="quem" required></label><label>O teu email<input name="email" type="email" required></label>
  <label>Descrição curta<textarea name="bio" rows="3" maxlength="1200">${esc(v.bio || "")}</textarea></label>
  ${Object.entries(LAB).map(([k, n]) => `<label>${n}<input name="l_${k}" type="url" placeholder="https://" value="${v[k] ? esc(URL_[k](v[k])) : ""}"></label>`).join("")}
  <h3>Para contratar</h3><p class="meta">Aparece na página para câmaras, festas e programadores te contactarem. Deixa em branco o que não quiseres mostrar.</p>
  <label>Email para contratação<input name="k_email" type="email" value="${esc(ED[a]?.contrato?.email || "")}"></label><label>Telefone<input name="k_tel" value="${esc(ED[a]?.contrato?.tel || "")}"></label>
  <label>Zona onde tocam (ex.: Viseu e todo o Centro)<input name="k_zona" value="${esc(ED[a]?.contrato?.zona || "")}"></label><label>Formação (ex.: quarteto, 4 músicos, 1h30 de concerto)<input name="k_formacao" value="${esc(ED[a]?.contrato?.formacao || "")}"></label>
  <h3>Corrigir</h3><p class="meta">Diz-nos o que está errado nesta página.</p><div class="corr">
  ${pr.length ? `<p class="meta">Concertos que não são vossos ou foram cancelados:</p>${pr.map((x, i) => `<label>${pd(x.d).getDate()} ${M[pd(x.d).getMonth()]} · ${esc(x.c.n)}${x.s.n ? " · " + esc(x.s.n) : ""}<select name="x${i}"><option value="">Está certo</option><option value="outro">Não é nosso</option><option value="cancelado">Foi cancelado</option></select></label>`).join("")}` : ""}
  <label>Terra (concelho onde nasceu ou onde a banda se formou)<input name="terra" value="${esc(v.terra || "")}"></label>
  <label>Género principal<select name="genero" class="sel-gen"><option value="">Como está</option></select></label>
  ${v.img ? `<label class="chk"><input type="checkbox" name="sem_foto"> A fotografia está errada: retirar</label>` : ""}</div>
  <h3>Fotografia</h3><p class="meta">Uma fotografia vossa para a página, com o nome de quem a tirou.</p>
  <label>Escolher fotografia<input type="file" name="foto" accept="image/jpeg,image/png,image/webp"></label>
  <label>Quem tirou a fotografia (aparece no crédito)<input name="foto_autor" maxlength="80"></label>
  <label class="chk"><input type="checkbox" name="foto_ok"> Temos o direito de usar esta fotografia e autorizamos o Musitu a mostrá-la.</label>
  ${v.fim ? "" : `<h3>Acrescentar concertos</h3>${[0, 1, 2].map(linha).join("")}`}
  <label>Outra correção ou mensagem para a equipa<textarea name="nota" rows="2" maxlength="600"></textarea></label>
  <input name="website" class="armadilha" tabindex="-1" autocomplete="off">
  <p id="ed-msg" class="meta"></p><div class="acoes"><button class="btn pri" value="enviar">Enviar</button><button class="btn" value="cancelar" formnovalidate>Cancelar</button></div></form>`;
  document.body.append(d); d.showModal(); opcoesGenero(d, a);
  d.querySelector("#fed").addEventListener("submit", async ev => {
    if (ev.submitter?.value !== "enviar") { d.close(); return; }
    ev.preventDefault();
    // a fotografia vai reduzida a 1600 px no lado maior, em JPG (mais leve e sem os dados escondidos da câmara)
    let foto = "";
    const fi = ev.target.querySelector("[name=foto]").files[0];
    if (fi) {
      if (!ev.target.querySelector("[name=foto_ok]").checked) { $("ed-msg").textContent = "Confirma que podem usar esta fotografia."; return; }
      $("ed-msg").textContent = "A preparar a fotografia…";
      try {
        const bm = await createImageBitmap(fi), k = Math.min(1, 1600 / Math.max(bm.width, bm.height)), cv = document.createElement("canvas");
        if (Math.min(bm.width, bm.height) < 300) { $("ed-msg").textContent = "A fotografia é demasiado pequena (mínimo 300 píxeis de lado)."; return; }
        cv.width = Math.round(bm.width * k); cv.height = Math.round(bm.height * k); cv.getContext("2d").drawImage(bm, 0, 0, cv.width, cv.height);
        foto = cv.toDataURL("image/jpeg", 0.86);
      } catch (e) { $("ed-msg").textContent = "Não foi possível ler essa fotografia. Experimenta um JPG."; return; }
    }
    const f = new FormData(ev.target), lig = {}, concertos = [];
    for (const k of Object.keys(LAB)) { const x = (f.get("l_" + k) || "").trim(); if (x && x !== (v[k] ? URL_[k](v[k]) : "")) lig[k] = x; }
    for (const i of [0, 1, 2]) if (f.get("d" + i) && f.get("sala" + i)) concertos.push({d: f.get("d" + i), h: f.get("h" + i), sala: f.get("sala" + i), cidade: f.get("cidade" + i), p: f.get("p" + i), g: f.get("g" + i) ? 1 : 0, u: f.get("u" + i)});
    const esconder = pr.map((x, i) => ({d: x.d, sala: x.s.n || "", n: x.c.n, m: f.get("x" + i)})).filter(x => x.m), terra = (f.get("terra") || "").trim();
    const contrato = {}; for (const k of ["email", "tel", "zona", "formacao"]) { const x = (f.get("k_" + k) || "").trim(); if (x && x !== (ED[a]?.contrato?.[k] || "")) contrato[k] = x; }
    const corpo = {artista: a, nome: v.n, contrato, quem: f.get("quem"), email: f.get("email"), bio: (f.get("bio") || "") === (v.bio || "") ? "" : f.get("bio"), lig, concertos, esconder, terra: terra !== (v.terra || "") ? terra : "", sem_foto: f.get("sem_foto") ? 1 : 0, nota: f.get("nota"), genero: f.get("genero") || "", website: f.get("website"),
      ...(foto ? {foto, foto_autor: f.get("foto_autor") || "", foto_ok: 1} : {})};
    $("ed-msg").textContent = "A enviar…";
    fetch("editar.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify(corpo)}).then(r => r.json())
      .then(r => { if (r.ok && r.aplicado) { aviso("Feito: a página já está atualizada"); setTimeout(() => location.reload(), 900); return; } if (r.ok) ev.target.innerHTML = `<h2>Obrigado!</h2><p>Recebemos as alterações para ${esc(v.n)}. Aparecem no site depois de vistas pela equipa. Depois da primeira aprovação, podes entrar com o teu email e as alterações seguintes entram logo.</p><div class="acoes"><button class="btn pri" value="cancelar">Fechar</button></div>`; else $("ed-msg").textContent = r.erro || "Não foi possível enviar."; })
      .catch(() => { $("ed-msg").textContent = "Não foi possível enviar. Tenta outra vez."; });
  });
  d.addEventListener("close", () => d.remove());
}

/* ---------- música por terra (concelho) ---------- */
const slugT = t => norm(t).replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
let TER = null;
const carregaTer = () => TER ? Promise.resolve(TER) : fetch("data/terras.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({})).then(x => (TER = x));
function terra(t) {
  $("v-terra").innerHTML = `<div class="carrega" role="status" aria-label="A carregar"><i></i><i></i><i></i></div>`;
  carregaTer().then(T => {
    if (t === "") return terras(T);
    // concelho sem músicos registados mas com concertos (páginas /terra/… vindas do Google)
    const lug = t => norm(t).replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, ""), s0 = !T[t] && Object.values(S).find(s => lug(s.c || s.n) === t);
    const x = T[t] || (s0 && {n: (s0.c || s0.n).replace(/^./, l => l.toUpperCase()), m: []}); if (!x) { $("v-terra").innerHTML = `<div class="vazio">Ainda não temos músicos registados deste concelho. <a href="#terras">Ver todos os concelhos</a></div>`; return; }
    const mus = (x.m || []).filter(a => A[a]), ativos = mus.filter(a => !A[a].fim), hist = mus.filter(a => A[a].fim);
    const nt = norm(x.n), h = somar(0), lim = somar(90);
    const conc = unicos(C.flatMap(c => { const s = S[c.l]; if (!s || norm(s.c || s.n || "") !== nt) return []; return c.d.filter(d => d >= h && d <= lim).map(d => ({c, s, d, dist: null})); }).sort((p, q) => p.d.localeCompare(q.d)));
    const daqui = unicos(mus.flatMap(a => proximas(a))).slice(0, 12);
    $("v-terra").innerHTML = `<div class="ficha" style="max-width:1100px"><a class="volta" href="#terras">← Todos os concelhos</a>
    <div class="cab"><div><h1>Música em ${esc(x.n)}</h1><p class="meta">${mus.length} ${mus.length === 1 ? "músico ou banda" : "músicos e bandas"} de ${esc(x.n)}${conc.length ? ` · ${conc.length} ${conc.length === 1 ? "concerto" : "concertos"} no concelho nos próximos 3 meses` : ""}</p></div></div>
    ${conc.length ? bloco(`Concertos em ${esc(x.n)}`, "Nos próximos 3 meses", conc.slice(0, 16), "") : ""}
    ${daqui.length ? bloco(`Os músicos de ${esc(x.n)} na estrada`, "Onde vão tocar a seguir", daqui, "") : ""}
    ${ativos.length ? `<section class="bloco"><div class="bloco-cab"><h2>Músicos e bandas</h2></div><div class="grelha">${ativos.map(a => cartao(a, `${proximas(a).length || "Sem"} ${proximas(a).length === 1 ? "concerto" : "concertos"}`)).join("")}</div></section>` : ""}
    ${hist.length ? `<section class="bloco"><div class="bloco-cab"><h2>Na história</h2></div><div class="grelha">${hist.map(a => cartao(a, "Histórico")).join("")}</div></section>` : ""}
    <p class="credito" style="margin-top:40px">A terra de cada músico vem da Wikidata (onde nasceu ou onde a banda se formou). Falta alguém? Diz-nos na página do músico, em «Editar esta página».</p></div>`;
  });
}
function terras(T) {
  const l = Object.entries(T).map(([k, x]) => [k, x, (x.m || []).filter(a => A[a]).length]).filter(x => x[2]).sort((p, q) => p[1].n.localeCompare(q[1].n, "pt"));
  $("v-terra").innerHTML = `<div class="ficha" style="max-width:1100px"><div class="cab"><div><h1>Música por concelho</h1><p class="meta">Os músicos e as bandas de cada terra, e os concertos lá.</p></div></div>
  <div class="salas">${l.map(([k, x, n]) => `<a class="sala-c" href="#t-${esc(k)}"><b>${esc(x.n)}</b><span>${n} ${n === 1 ? "músico" : "músicos"}</span></a>`).join("")}</div></div>`;
}

/* ---------- para contratar ---------- */
function contratoHTML(a) {
  // dossiê para programadores (/nome/dossie): sempre; email e telefone só se o músico os quis à vista, senão o formulário do dossiê
  if (A[a]?.fim) return "";
  const k = ED[a]?.contrato || {}, form = k.form || ED[a]?.verificado;
  return `<div class="contrato"><b>Para contratar</b>${k.formacao ? `<p>${esc(k.formacao)}</p>` : ""}${k.zona ? `<p class="meta">Zona: ${esc(k.zona)}</p>` : ""}
  <div class="botoes">${k.email ? `<a class="btn pri" href="mailto:${esc(k.email)}?subject=${encodeURIComponent("Contratação · " + A[a].n + " (via Musitu)")}">Enviar email</a>` : form ? `<a class="btn pri" href="/${esc(a)}/dossie#contacto">Contactar</a>` : ""}${k.tel ? `<a class="btn" href="tel:${esc(k.tel.replace(/ /g, ""))}">${esc(k.tel)}</a>` : ""}<a class="btn" href="/${esc(a)}/dossie">Dossiê de imprensa</a></div></div>`;
}
/* região e estilos de cada músico, tirados dos concertos (atuais e passados) */
function perfil(a) {
  const dz = {}, es = {}, cid = perfil.cid ||= Object.values(S).reduce((o, s) => (s.c && s.dist && (o[norm(s.c)] = s.dist), o), {});
  for (const c of porArt[a] || []) { const s = S[c.l]; if (s?.dist) dz[s.dist] = (dz[s.dist] || 0) + 2; for (const t of c.c || []) if (t !== "musica") es[t] = (es[t] || 0) + 1; }
  for (const [, , terra] of (ARQ || {})[a] || []) { const d = cid[norm(terra)]; if (d) dz[d] = (dz[d] || 0) + 1; }
  const top = o => Object.entries(o).sort((x, y) => y[1] - x[1]).map(x => x[0]);
  return {dist: top(dz), estilos: top(es)};
}
function contratar() {
  const sel = contratar.st ||= {dist: distLocal(), estilo: "", contacto: false};
  const go = () => {
    const l = Object.keys(A).filter(a => !A[a].fim).map(a => [a, perfil(a), ED[a]?.contrato]).filter(([a, p, k]) =>
      (!sel.dist || p.dist.includes(sel.dist) || (k?.zona && norm(k.zona).includes(norm(sel.dist)))) && (!sel.estilo || p.estilos.includes(sel.estilo)) && (!sel.contacto || k?.email || k?.tel) && (p.dist.length || k))
      .sort((x, y) => (!!(y[2]?.email || y[2]?.tel) - !!(x[2]?.email || x[2]?.tel)) || ((porArt[y[0]] || []).length - (porArt[x[0]] || []).length) || A[x[0]].n.localeCompare(A[y[0]].n, "pt"));
    $("l-ctr").innerHTML = l.slice(0, 240).map(([a, p, k]) => cartao(a, [(k?.email || k?.tel) ? "Contacto direto" : "", p.dist[0] || "", (CATS[p.estilos[0]] || "")].filter(Boolean).join(" · "))).join("") || `<div class="vazio" style="grid-column:1/-1">Não encontrámos músicos com estes filtros. Experimenta outra zona ou outro estilo.</div>`;
    $("c-ctr").textContent = `${l.length} ${l.length === 1 ? "músico ou banda" : "músicos e bandas"}${sel.dist ? " que tocam no distrito de " + sel.dist : ""}. Primeiro os que deixaram contacto direto.`;
  };
  const dists = [...new Set(Object.values(S).map(s => s.dist).filter(Boolean))].sort((x, y) => x.localeCompare(y, "pt"));
  $("v-contratar").innerHTML = `<div class="cab"><div><h1>Contratar músicos</h1><p class="meta">Para câmaras, festas, festivais, casamentos e programadores. Escolhe a zona e o estilo.</p></div></div>
  <div class="botoes"><select id="ctr-d" aria-label="Distrito"><option value="">Todo o país</option>${dists.map(d => `<option${d === sel.dist ? " selected" : ""}>${esc(d)}</option>`).join("")}</select>
  <select id="ctr-e" aria-label="Estilo"><option value="">Todos os estilos</option>${Object.entries(CATS).filter(([k]) => k !== "musica").map(([k, n]) => `<option value="${k}"${k === sel.estilo ? " selected" : ""}>${esc(n)}</option>`).join("")}</select>
  <label class="chk"><input type="checkbox" id="ctr-k"${sel.contacto ? " checked" : ""}> Só com contacto direto</label></div>
  <p class="conta" id="c-ctr"></p><div class="grelha" id="l-ctr"></div>
  <div class="convite"><div><h2>Tocas e queres aparecer aqui?</h2><p>Procura a tua página e carrega em «Editar esta página» para deixares um contacto para contratação.</p></div><a class="btn pri" href="#artistas">Encontrar a minha página</a></div>`;
  $("ctr-d").onchange = e => { sel.dist = e.target.value; go(); };
  $("ctr-e").onchange = e => { sel.estilo = e.target.value; go(); };
  $("ctr-k").onchange = e => { sel.contacto = e.target.checked; go(); };
  if (ARQ) go(); else { $("c-ctr").textContent = "A carregar…"; carregaArq().then(go); }
}

/* ---------- memória: concertos passados, discos e membros ---------- */
function carregaArq() { return ARQ ? Promise.resolve(ARQ) : fetch("data/arquivo.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({})).then(x => (ARQ = x)); }
// concertos passados e alinhamentos do setlist.fm: data/alinhamentos/NN.json (scripts/alinhamentos.py), NN como em data/historia
const ALP = {};
function alin(a) { const n = parteH(a); return (ALP[n] ||= fetch(`data/alinhamentos/${n}.json`, {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({}))).then(x => x[a] || null); }
let PAIS = null; const pais = c => { try { return (PAIS ||= new Intl.DisplayNames(["pt-PT"], {type: "region"})).of(c); } catch (e) { return c; } };
const musica = m => Array.isArray(m) ? `${esc(m[0])} <small>(de ${esc(m[1])})</small>` : esc(m);
function arquivo(a) {
  Promise.all([carregaArq(), alin(a)]).then(([x, sf]) => {
    const h = somar(0), vistos = new Set(), l = [];
    // o arquivo e também os dias que já passaram dos concertos carregados (festivais de vários dias, por exemplo)
    const extra = (porArt[a] || []).flatMap(c => c.d.filter(d => d < h).map(d => [d, S[c.l]?.n || "", S[c.l]?.c || ""]));
    // setlist.fm: [data, sala, terra, país, digressão, id, sets]; o mesmo dia já guardado fica com o alinhamento do setlist.fm
    const sfl = (sf?.l || []).map(([d, s, t, cc, tour, id, sets]) => [d, s, t + (cc && cc !== "PT" ? ", " + pais(cc) : ""), {tour, id, sets}]);
    for (const e of sfl) vistos.add(e[0]);
    for (const e of [...sfl, ...(x[a] || []).filter(e => !vistos.has(e[0])), ...extra.filter(e => !vistos.has(e[0]))]) { const k = e[0] + "|" + norm(e[2] || e[1]); if (e[0] < h && !vistos.has(k)) { vistos.add(k); l.push(e); } }
    l.sort((p, q) => q[0].localeCompare(p[0]));
    if (!l.length || !$("arq") || location.hash !== "#a-" + a) return;
    const salas = new Set(l.map(e => e[1])).size, li = ([d, s, t, m], i) => `<li><span>${pd(d).getDate()} ${M[pd(d).getMonth()]} ${pd(d).getFullYear()}</span>${esc(s)}${t && t !== s ? `, ${esc(t)}` : ""}${m?.sets?.length ? ` <button class="lk ver-alin" type="button" data-i="${i}">Alinhamento</button>` : ""}</li>`;
    const comSets = l.filter(e => e[3]?.sets?.length), n = Math.max(sf?.n || 0, l.length);
    // as músicas mais tocadas nos últimos concertos com alinhamento
    const conta = {}; for (const e of comSets) for (const m of new Set(e[3].sets.flatMap(([, ms]) => ms.map(x => Array.isArray(x) ? x[0] : x)))) conta[m] = (conta[m] || 0) + 1;
    const top = Object.entries(conta).filter(([, c]) => c > 1).sort((p, q) => q[1] - p[1]).slice(0, 10);
    const alinH = e => `<div class="alin"><p class="meta">${pd(e[0]).getDate()} de ${MM[pd(e[0]).getMonth()]} de ${pd(e[0]).getFullYear()} · ${esc(e[1])}${e[2] ? ", " + esc(e[2]) : ""}${e[3].tour ? ` · ${esc(e[3].tour)}` : ""}</p>
      ${e[3].sets.map(([enc, ms]) => `${enc ? `<p class="encore">Encore</p>` : ""}<ol>${ms.map(m => `<li>${musica(m)}</li>`).join("")}</ol>`).join("")}
      <p class="credito"><a href="${esc(e[3].id ? "https://www.setlist.fm/setlist/" + e[3].id : "https://www.setlist.fm/")}" target="_blank" rel="noopener">Ver no setlist.fm</a></p></div>`;
    const ult = comSets[0];
    $("arq").innerHTML = `${ult ? `<h2>Último alinhamento</h2>${alinH(ult)}` : ""}
    ${top.length >= 3 ? `<h2>As mais tocadas</h2><p class="meta">Nos últimos ${comSets.length} concertos com alinhamento.</p><ol class="top-mus">${top.map(([m, c]) => `<li>${esc(m)} <small>${c}×</small></li>`).join("")}</ol>` : ""}
    <h2>Já tocou em</h2><p class="meta">${n} ${n === 1 ? "concerto" : "concertos"}${sf ? (n > l.length ? " registados; aqui os mais recentes" : "") : ` em ${salas} ${salas === 1 ? "sala" : "salas"} desde que o Musitu começou a guardar`}.</p>
    <ul class="arq">${l.slice(0, 12).map(li).join("")}</ul>${l.length > 12 ? `<button class="btn mais-arq" type="button">Ver todos (${l.length})</button>` : ""}
    ${sf ? `<p class="credito">Concertos passados e alinhamentos: <a href="https://www.setlist.fm/" target="_blank" rel="noopener">setlist.fm</a>. Falta algum? Qualquer pessoa pode acrescentar lá.</p>` : ""}`;
    const ul = $("arq").querySelector("ul.arq"), b = $("arq").querySelector(".mais-arq");
    if (b) b.onclick = () => { ul.innerHTML = l.map(li).join(""); b.remove(); };
    ul.onclick = e => { const t = e.target.closest(".ver-alin"); if (!t) return; const li = t.closest("li"), ab = li.querySelector(".alin");
      if (ab) { ab.remove(); return; } li.insertAdjacentHTML("beforeend", alinH(l[+t.dataset.i])); };
  });
}

/* ---------- lançamentos novos: data/lancamentos.json (scripts/lancamentos.py; MusicBrainz e Discogs, capas da Cover Art Archive) ---------- */
let LAN = null, filtroL = "";
const carregaLan = () => LAN ||= fetch("data/lancamentos.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({})).then(x => (x.l || []).filter(y => y.a.some(s => A[s])));
const TIPO_L = {a: "Álbum", e: "EP", s: "Single", o: "Disco"};
const dataL = d => { const x = pd(d); return `${x.getDate()} ${M[x.getMonth()]}${x.getFullYear() !== new Date().getFullYear() ? " " + x.getFullYear() : ""}`; };
function discoL(x, semNome) {
  const meus = x.a.filter(s => A[s]), fonte = x.mb ? `https://musicbrainz.org/release-group/${x.mb}` : `https://www.discogs.com/release/${String(x.dg).slice(1)}`;
  return `<div class="disco"><a class="capa-d" href="#a-${esc(meus[0])}">${x.c ? `<img src="https://coverartarchive.org/release-group/${esc(x.mb)}/front-250" alt="" loading="lazy" onerror="this.remove()">` : ""}<span>${esc(x.t)}</span></a>
    <b><a href="${esc(fonte)}" target="_blank" rel="noopener">${esc(x.t)}</a></b>${semNome ? "" : `<span class="quem">${meus.map(s => `<a href="#a-${esc(s)}">${esc(A[s].n)}</a>`).join(", ")}</span>`}
    <small>${TIPO_L[x.ty] || "Disco"}${x.v ? " ao vivo" : ""} · ${x.d > somar(0) ? "sai a " : ""}${dataL(x.d)}</small></div>`;
}
function lancamentos() {
  carregaLan().then(l => {
    if (location.hash.slice(1).split("?")[0] !== "lancamentos") return;
    const h = somar(0), h7 = somar(-7), h30 = somar(-30), meus = new Set(seg);
    const f = l.filter(x => (!filtroL || (filtroL === "s" ? x.ty === "s" : filtroL === "meus" ? x.a.some(s => meus.has(s)) : x.ty !== "s")));
    const grupos = [["Para breve", f.filter(x => x.d > h).reverse()], ["Saiu esta semana", f.filter(x => x.d <= h && x.d > h7)], ["Este mês", f.filter(x => x.d <= h7 && x.d > h30)]];
    const meses = {}; for (const x of f.filter(x => x.d <= h30)) (meses[x.d.slice(0, 7)] ||= []).push(x);
    for (const m of Object.keys(meses).sort().reverse()) { const [y, mm] = m.split("-"); grupos.push([MM[+mm - 1][0].toUpperCase() + MM[+mm - 1].slice(1) + (+y !== new Date().getFullYear() ? " de " + y : ""), meses[m]]); }
    const semana = l.filter(x => x.d <= h && x.d > h7).length;
    $("v-lancamentos").innerHTML = `<div class="ficha lanc"><h1>Lançamentos</h1>
    <p class="sem-res">${semana ? `<b>${semana}</b> ${semana === 1 ? "disco ou single novo" : "discos e singles novos"} de músicos portugueses esta semana.` : "Os discos e singles novos dos músicos portugueses."}</p>
    <div class="chips" id="lanc-f">${[["", "Tudo"], ["d", "Álbuns e EPs"], ["s", "Singles"], ["meus", "Os que sigo"]].map(([k, t]) => `<button data-fl="${k}" aria-pressed="${k === filtroL}">${t}</button>`).join("")}</div>
    ${grupos.filter(g => g[1].length).map(([t, xs]) => `<h2 class="sem-dia">${t} <small>${xs.length}</small></h2><div class="discos">${xs.slice(0, 60).map(x => discoL(x)).join("")}</div>`).join("")
      || `<div class="vazio">${filtroL === "meus" ? "Nenhum dos músicos que segues lançou nada nestes meses." : "Ainda não há lançamentos nesta lista."}</div>`}
    <p class="credito" style="margin-top:40px">Datas e títulos da <a href="https://musicbrainz.org/" target="_blank" rel="noopener">MusicBrainz</a> e do Discogs (data provided by Discogs); capas da <a href="https://coverartarchive.org/" target="_blank" rel="noopener">Cover Art Archive</a>. Falta algum disco? Acrescenta-o na MusicBrainz e aparece aqui no dia seguinte.</p></div>`;
    $("lanc-f").onclick = e => { const b = e.target.closest("[data-fl]"); if (b) { filtroL = b.dataset.fl; lancamentos(); } };
  });
}
// na página do músico: o que saiu nos últimos 120 dias e o que está anunciado
function lancMusico(a) {
  carregaLan().then(l => {
    const el = $("lanc"); if (!el || location.hash !== "#a-" + a) return;
    const xs = l.filter(x => x.a.includes(a) && x.d > somar(-120)); if (!xs.length) return;
    el.innerHTML = `<h2>${xs.some(x => x.d <= somar(0)) ? "Lançamento recente" + (xs.length > 1 ? "s" : "") : "Vem aí"}</h2><div class="discos">${xs.map(x => discoL(x, true)).join("")}</div>
      <p class="meta"><a href="#lancamentos">Todos os lançamentos novos</a></p>`;
  });
}

/* onde ouvir: data/ouvir.json (Spotify, Bandcamp, YouTube, Apple Music, Deezer, SoundCloud; vindos da Wikidata e da MusicBrainz) */
const OUV_LAB = {sp: "Spotify", bc: "Bandcamp", yt: "YouTube", am: "Apple Music", dz: "Deezer", sc: "SoundCloud"};
const OUV_URL = {sp: x => `https://open.spotify.com/artist/${x}`, bc: x => `https://${x}.bandcamp.com/`, yt: x => /^https?:/.test(x) ? x : `https://www.youtube.com/channel/${x}`,
  am: x => `https://music.apple.com/pt/artist/${x}`, dz: x => `https://www.deezer.com/artist/${x}`, sc: x => `https://soundcloud.com/${x}`};
let OUV = null;
function ouvir(a) {
  (OUV ||= fetch("data/ouvir.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({}))).then(o => {
    const v = A[a], el = $("ouvir"); if (!v || !el || location.hash !== "#a-" + a) return;
    const l = {...(o[a] || {})}; for (const k of ["sp", "bc", "yt"]) if (v[k]) l[k] = v[k];  // o que o próprio músico editou ganha
    const ks = Object.keys(OUV_LAB).filter(k => l[k]);
    const ext = k => `<a href="${esc(/^https?:/.test(l[k]) ? l[k] : OUV_URL[k](l[k]))}" target="_blank" rel="noopener">${OUV_LAB[k]}</a>`;
    if (!ks.length) { if (!v.fim) el.innerHTML = `<div class="links ouvir"><a href="https://www.youtube.com/results?search_query=${encodeURIComponent(v.n)}" target="_blank" rel="noopener">Procurar no YouTube</a></div>`; return; }
    el.innerHTML = `<h2>Ouvir</h2><div class="links ouvir">${l.sp ? `<button class="btn pri" type="button" id="b-ouvir"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z" fill="currentColor"/></svg>Ouvir aqui</button>` : ""}${ks.map(ext).join("")}</div><div id="leitor"></div>`;
    if (l.sp) $("b-ouvir").onclick = e => { e.currentTarget.remove();
      $("leitor").innerHTML = `<iframe title="${esc(v.n)} no Spotify" src="https://open.spotify.com/embed/artist/${encodeURIComponent(l.sp)}?theme=0" width="100%" height="352" frameborder="0" allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture" loading="lazy"></iframe>`; };
  });
}

/* músicos parecidos: os mesmos géneros (data/generos.json), a mesma terra e quem tem concertos marcados */
function parecidos(a) {
  Promise.all([GEN ||= fetch("data/generos.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({})), carregaArq()]).then(([g, arq]) => {
    const el = $("parec"), v = A[a]; if (!el || !v || location.hash !== "#a-" + a || !g.a?.[a]) return;
    const gs = s => [g.a[s], ...(g.m?.[s] || [])].filter(Boolean), meus = gs(a), ter = norm(v.terra || "");
    const r = [];
    for (const s in g.a) {
      if (s === a || !A[s]) continue;
      const os = gs(s); let p = 0;
      if (os[0] === meus[0]) p += 3; else if (os.includes(meus[0]) || meus.includes(os[0])) p += 2;
      p += os.slice(1).filter(x => meus.slice(1).includes(x)).length;
      if (!p) continue;
      if (ter && norm(A[s].terra || "") === ter) p += 1.5;
      if ((porArt[s] || []).length || arq[s]) p += 1;  // tem concertos, marcados ou já tocados
      if (A[s].wp) p += 1;
      if (A[s].sp || A[s].bc) p += 0.5;
      if (A[s].img) p += 0.5;
      if (A[s].fim) p -= 1;
      r.push([s, p + (hash(a + s) % 100) / 1000]);  // desempate sempre igual para o mesmo músico
    }
    r.sort((x, y) => y[1] - x[1]);
    const l = r.slice(0, 10).map(x => x[0]); if (!l.length) return;
    const nomeG = (g.f || {})[meus[0]] || "";
    el.innerHTML = `<h2>Músicos parecidos</h2><div class="fila retratos">${l.map(s => { const n = proximas(s).length;
      return cartao(s, n ? `${n} ${n === 1 ? "concerto" : "concertos"}` : A[s].terra || (g.f || {})[g.a[s]] || ""); }).join("")}</div>
      ${nomeG ? `<p class="meta"><a href="#g-${esc(meus[0])}">Ver todos em «${esc(nomeG)}»</a></p>` : ""}`;
  });
}

/* história e fotografias ao longo dos anos: data/historia/NN.json (scripts/historia.py)
   texto da Wikipédia, factos da Wikidata, fotografias da Wikimedia Commons; NN = soma dos códigos das letras % 32 */
const HP = {};
const parteH = a => String([...a].reduce((t, c) => t + c.charCodeAt(0), 0) % 32).padStart(2, "0");
function hist(a) { const n = parteH(a); return (HP[n] ||= fetch(`data/historia/${n}.json`, {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({}))).then(x => x[a] || null); }
const FOTO_C = (f, w) => `https://commons.wikimedia.org/wiki/Special:FilePath/${encodeURIComponent(f)}?width=${w}`;
const wpUrl = t => "https://pt.wikipedia.org/wiki/" + encodeURIComponent(t.replace(/ /g, "_"));
// idade dos músicos (data/idades.json, da Wikidata): «Nasceu a 9 de junho de 1977 (49 anos)», como em pagina.php
let IDP; const idades = () => IDP ||= fetch("data/idades.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({}));
function idade(a) {
  idades().then(I => {
    const [n, m] = I[a] || [], el = $("idade"); if (!n || !el || location.hash !== "#a-" + a) return;
    const MS = "janeiro fevereiro março abril maio junho julho agosto setembro outubro novembro dezembro".split(" ");
    const t = d => d.length === 10 ? `a ${+d.slice(8)} de ${MS[+d.slice(5, 7) - 1]} de ${d.slice(0, 4)}` : `em ${d}`;
    const f = m || somar(0), anos = n.length === 10 && f.length === 10 ? f.slice(0, 4) - n.slice(0, 4) - (f.slice(5) < n.slice(5) ? 1 : 0) : 0;
    el.textContent = `Nasceu ${t(n)}${anos && !m ? ` (${anos} anos)` : ""}${m ? `. Morreu ${t(m)}${anos ? `, com ${anos} anos` : ""}` : ""}`;
  });
}
function factos(a, h, mbx) {
  const el = $("factos"), v = A[a]; if (!el) return;
  const ini = h?.ini || mbx?.ini, fim = h?.fim || mbx?.fim || null, de = h?.de || mbx?.de, grupo = h?.g || h?.m?.length || mbx?.grupo;
  if (!ini && !de) return;
  const t = [];
  const ondeF = de && grupo && !v.terra;  // a terra do Musitu já aparece por cima
  if (ini) t.push(`${grupo ? "Formados em" : "Em atividade desde"} ${ini}${ondeF ? ", em " + esc(de) : ""}`);
  else if (ondeF) t.push(`Formados em ${esc(de)}`);
  if (fim && (v.fim || h?.fim)) t.push(`${grupo ? "Separaram-se em" : "Até"} ${fim}`);
  if (ini && !(v.fim || h?.fim)) { const n = new Date().getFullYear() - ini; if (n > 1) t.push(`${n} anos de música`); }
  el.innerHTML = t.join(" · ");
}
function historia(a) {
  hist(a).then(h => {
    const v = A[a]; if (!h || !v || location.hash !== "#a-" + a) return;
    historia.h = {a, h};
    factos(a, h, discos.mbx?.[a]);
    const cred = h.w ? `<p class="credito">Texto da <a href="${esc(wpUrl(h.w))}" target="_blank" rel="noopener">Wikipédia</a>, escrito pelos seus <a href="${esc("https://pt.wikipedia.org/w/index.php?action=history&title=" + encodeURIComponent(h.w))}" target="_blank" rel="noopener">autores</a> · <a href="https://creativecommons.org/licenses/by-sa/4.0/deed.pt" target="_blank" rel="noopener">CC BY-SA 4.0</a>. O próprio projeto pode substituí-lo na página.</p>` : "";
    if (!v.bio && h.t?.length && $("wbio")) $("wbio").innerHTML = h.t.map(p => `<p class="bio">${esc(p)}</p>`).join("") + (h.h?.length ? "" : cred);
    if (h.h?.length && $("hist")) {
      const corpo = h.h.map(([t, ps], i) => `${i === 0 && /^hist[oó]ria$/i.test(t) ? "" : `<h3>${esc(t)}</h3>`}${ps.map(p => `<p>${esc(p)}</p>`).join("")}`).join("");
      $("hist").innerHTML = `<h2>História</h2><div class="historia"><div class="txt fechado">${corpo}</div><button class="btn ler-mais" type="button">Ler a história toda</button>
        <p class="credito"><a href="${esc(wpUrl(h.w))}" target="_blank" rel="noopener">Continua na Wikipédia</a></p>${cred}</div>`;
      const txt = $("hist").querySelector(".txt"), b = $("hist").querySelector(".ler-mais");
      if (txt.scrollHeight <= txt.clientHeight + 40) { txt.classList.remove("fechado"); b.remove(); }
      else b.onclick = () => { txt.classList.remove("fechado"); b.remove(); };
    }
    // fotografias: Wikimedia Commons (f) e Openverse (o: Flickr e outros arquivos com licença livre), cada uma com autor e licença
    const fs = [...(h.f || []).map(([f, ano, au, lic, lu]) => ({src: FOTO_C(f, 480), pag: "https://commons.wikimedia.org/wiki/File:" + encodeURIComponent(f.replace(/ /g, "_")), ano, au, lic, lu, fonte: "Wikimedia Commons"})),
      ...(h.o || []).map(([src, ano, au, lic, lu, pag]) => ({src, pag, ano, au, lic, lu, fonte: /flickr/.test(pag) ? "Flickr" : (() => { try { return new URL(pag).hostname.replace(/^www\./, ""); } catch (e) { return "Openverse"; } })()}))]
      .sort((x, y) => (x.ano || 9999) - (y.ano || 9999));
    if (!v.img && !v.fp && h.o?.length && document.querySelector(".capa .ft")) {
      const o = fs.find(x => x.fonte !== "Wikimedia Commons");
      document.querySelector(".capa .ft").innerHTML = `<img src="${esc(o.src)}" alt="" onerror="this.remove()">`;
      document.querySelector(".capa .ft").insertAdjacentHTML("afterend", `<div class="credito">Fotografia: ${o.au ? esc(o.au) + " · " : ""}<a href="${esc(o.pag)}" target="_blank" rel="noopener">${esc(o.fonte)}</a> · ${esc(o.lic)}</div>`);
    }
    if (fs.length && $("fotos")) {
      const anos = [...new Set(fs.map(f => f.ano).filter(Boolean))], fontes = [...new Set(fs.map(f => f.fonte))];
      const resumo = anos.length > 1 ? `De ${anos[0]} a ${anos[anos.length - 1]}, em ${fs.length} fotografias.` : anos.length ? `${fs.length === 1 ? "Uma fotografia" : fs.length + " fotografias"} de ${anos[0]}.` : `${fs.length === 1 ? "Uma fotografia" : fs.length + " fotografias"}.`;
      $("fotos").innerHTML = `<h2>${anos.length > 1 ? "Ao longo dos anos" : "Fotografias"}</h2><p class="meta">${resumo}</p>
      <div class="fila galeria">${fs.map(x => `<figure><a href="${esc(x.pag)}" target="_blank" rel="noopener"><img src="${esc(x.src)}" alt="${esc(v.n)}${x.ano ? " em " + x.ano : ""}" loading="lazy" onerror="this.closest('figure').remove()"></a>
        <figcaption><b>${x.ano || "Sem data"}</b><span>${x.au ? esc(x.au) + " · " : ""}${x.lu ? `<a href="${esc(x.lu)}" target="_blank" rel="noopener">${esc(x.lic)}</a>` : esc(x.lic)}${x.fonte !== "Wikimedia Commons" ? " · " + esc(x.fonte) : ""}</span></figcaption></figure>`).join("")}</div>
      <p class="credito">Fotografias da ${fontes.map(f => f === "Wikimedia Commons" ? `<a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a>` : esc(f)).join(" e de ")}${h.o?.length ? ` (encontradas no <a href="https://openverse.org/" target="_blank" rel="noopener">Openverse</a>)` : ""}, com o autor e a licença de cada uma. Tens fotografias tuas? Podes partilhá-las na Wikimedia Commons.</p>`;
    }
  });
}

const pausa = ms => new Promise(r => setTimeout(r, ms));
async function mb(url) {
  const k = "mb:" + url, c = le(k, null); if (c && c.t > Date.now() - 7 * 864e5) return c.d;
  const r = await fetch("https://musicbrainz.org/ws/2/" + url + (url.includes("?") ? "&" : "?") + "fmt=json"); if (!r.ok) throw r.status;
  const d = await r.json(); try { guarda(k, {t: Date.now(), d}); } catch (e) {} return d;
}
const MBH = {};
async function discos(a) {
  const v = A[a]; if (!(v?.mb || v?.dg || v?.q) || !$("mbz")) return;
  if (MBH[a] != null) { $("mbz").innerHTML = MBH[a]; if (discos.mbx?.[a]?.grupo) factos(a, historia.h?.a === a ? historia.h.h : null, discos.mbx[a]); return; }
  if (discos.a === a) return; discos.a = a; // já está a ser pedido
  try {
    // a MusicBrainz recusa pedidos quando está ocupada: cada pedido tenta duas vezes e um não impede o outro
    const tenta = async u => { try { return await mb(u); } catch (e) { await pausa(2500); try { return await mb(u); } catch (e2) { return {}; } } };
    const rg = v.mb ? await tenta(`release-group?artist=${v.mb}&limit=100&type=album|ep`) : {}; if (v.mb) await pausa(1200);
    const rel = v.mb ? await tenta(`artist/${v.mb}?inc=artist-rels`) : {};
    const nome = r => PORMB[r.artist.id] ? `<a href="#a-${esc(PORMB[r.artist.id])}">${esc(r.artist.name)}</a>` : esc(r.artist.name);
    const anos = r => [r.begin, r.end].filter(Boolean).map(x => x.slice(0, 4)).join("–");
    const mem = (rel.relations || []).filter(r => r.type === "member of band");
    const membros = mem.filter(r => r.direction === "backward"), bandas = mem.filter(r => r.direction === "forward");
    const ds = (rg["release-groups"] || []).filter(x => !(x["secondary-types"] || []).length).sort((x, y) => (x["first-release-date"] || "9").localeCompare(y["first-release-date"] || "9"));
    let h = "";
    const ls = rel["life-span"] || {};
    (discos.mbx ||= {})[a] = {ini: +(ls.begin || "").slice(0, 4) || null, fim: +(ls.end || "").slice(0, 4) || null, de: rel["begin-area"]?.name || "", grupo: rel.type === "Group"};
    if (rel.type === "Group" || rel.type === "Orchestra" || rel.type === "Choir") factos(a, historia.h?.a === a ? historia.h.h : null, discos.mbx[a]);
    const liM = r => `<li><span>${anos(r) || ""}</span>${nome(r)}${(r.attributes || []).length ? ` · ${esc(r.attributes.join(", "))}` : ""}</li>`;
    const ini = r => r.begin || "9999", antigo = r => r.ended || r.end;
    const atuais = membros.filter(r => !antigo(r)).sort((x, y) => ini(x).localeCompare(ini(y))), antigos = membros.filter(antigo).sort((x, y) => ini(x).localeCompare(ini(y)));
    if (atuais.length) h += `<h2>${v.fim ? "Membros" : antigos.length ? "Membros atuais" : "Membros"}</h2><ul class="arq">${atuais.map(liM).join("")}</ul>`;
    if (antigos.length) h += `<h2>${atuais.length && !v.fim ? "Antigos membros" : "Membros"}</h2><ul class="arq">${antigos.map(liM).join("")}</ul>`;
    let wdM = false;
    if (!membros.length) { const hw = await hist(a);
      if (hw?.m?.length) {
        const nomeQ = ([n, q]) => PORQ[q] ? `<a href="#a-${esc(PORQ[q])}">${esc(n)}</a>` : esc(n), anosQ = ([, , i, f]) => [i, f].filter(Boolean).join("–") || "";
        const comDatas = hw.m.some(m => m[2] || m[3]), at = comDatas ? hw.m.filter(m => !m[3]) : hw.m, an = comDatas ? hw.m.filter(m => m[3]) : [];
        if (at.length) h += `<h2>${an.length && !v.fim ? "Membros atuais" : "Membros"}</h2><ul class="arq">${at.map(m => `<li><span>${anosQ(m)}</span>${nomeQ(m)}</li>`).join("")}</ul>`;
        if (an.length) h += `<h2>${at.length && !v.fim ? "Antigos membros" : "Membros"}</h2><ul class="arq">${an.map(m => `<li><span>${anosQ(m)}</span>${nomeQ(m)}</li>`).join("")}</ul>`;
        wdM = true;
        if (at.length || an.length) h += `<p class="credito">Membros: <a href="https://www.wikidata.org/wiki/${esc(v.q)}" target="_blank" rel="noopener">Wikidata</a>.</p>`;
      } }
    if (bandas.length) h += `<h2>Fez parte de</h2><ul class="arq">${bandas.map(r => `<li><span>${anos(r) || ""}</span>${nome(r)}</li>`).join("")}</ul>`;
    if (ds.length) h += `<h2>Discos</h2><ul class="arq">${ds.map(x => `<li><span>${(x["first-release-date"] || "").slice(0, 4)}</span>${esc(x.title)}${x["primary-type"] === "EP" ? " · EP" : ""}</li>`).join("")}</ul>`;
    if (membros.length || bandas.length || ds.length) h += `<p class="credito">Discos e membros: <a href="https://musicbrainz.org/artist/${esc(v.mb)}" target="_blank" rel="noopener">MusicBrainz</a>. Falta alguma coisa? Qualquer pessoa pode acrescentar lá.</p>`;
    if (v.dg && !ds.length) h += await discogsHtml(v, !membros.length && !bandas.length && !wdM);
    if (h) MBH[a] = h;
    if (h && location.hash === "#a-" + a && $("mbz")) $("mbz").innerHTML = MBH[a];
  } catch (e) {}
  discos.a = null;
}

// discografia do Discogs (dados CC0), quando a MusicBrainz não tem discos: data/discos/NN.json, NN = id % 32
const DGP = {};
async function discogsHtml(v, comMembros) {
  try {
    const n = String(v.dg % 32).padStart(2, "0");
    DGP[n] = DGP[n] || fetch(`data/discos/${n}.json`).then(r => r.ok ? r.json() : {}).catch(() => ({}));
    const x = (await DGP[n])[v.dg]; if (!x) return "";
    const porNome = {}; for (const k in A) porNome[A[k].n.toLowerCase()] = k;
    const nome = t => porNome[t.toLowerCase()] ? `<a href="#a-${esc(porNome[t.toLowerCase()])}">${esc(t)}</a>` : esc(t);
    let h = "";
    if (comMembros && x.m?.length) h += `<h2>Membros</h2><ul class="arq">${x.m.map(t => `<li><span></span>${nome(t)}</li>`).join("")}</ul>`;
    if (comMembros && x.gr?.length) h += `<h2>Fez parte de</h2><ul class="arq">${x.gr.map(t => `<li><span></span>${nome(t)}</li>`).join("")}</ul>`;
    if (x.d?.length) h += `<h2>Discos</h2><ul class="arq">${x.d.map(([ano, t, ed]) => `<li><span>${ano || ""}</span>${esc(t)}${ed ? ` · ${esc(ed)}` : ""}</li>`).join("")}</ul>`;
    return h ? h + `<p class="credito">Data provided by <a href="https://www.discogs.com/artist/${esc(v.dg)}" target="_blank" rel="noopener">Discogs</a> (dados do Discogs).</p>` : "";
  } catch (e) { return ""; }
}

/* ---------- avisos por email e concerto rápido ---------- */
/* quem já pediu avisos neste navegador: o «Seguir» passa a contar também para os emails */
function sincAvisos(x) {
  const k = le("avisos", ""); if (!k) return;
  fetch("alerta.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({k, ...x})}).then(r => r.json())
    .then(r => { if (r.fim) guarda("avisos", ""); }).catch(() => {});
}
function pedirAvisos(lista) {
  if (!lista.length) return aviso("Segue primeiro um músico");
  const d = document.createElement("dialog"), z = distLocal();
  const dists = [...new Set(Object.values(S).map(s => s.dist).filter(Boolean))].sort((x, y) => x.localeCompare(y, "pt"));
  d.innerHTML = `<form method="dialog"><h2>Avisos por email</h2><p class="meta">Recebes um email quando ${lista.length === 1 ? esc(A[lista[0]].n) : `um dos ${lista.length} músicos que segues`} anunciar um concerto novo. Os músicos que seguires depois, neste navegador, entram também. Enviamos primeiro um email para confirmares e podes sair quando quiseres.</p>
  <label>O teu email<input name="email" type="email" required autocomplete="email"></label>
  <label>Só concertos em<select name="z"><option value="">Todo o país</option>${dists.map(x => `<option${x === z ? " selected" : ""}>${esc(x)}</option>`).join("")}</select></label><input name="website" class="armadilha" tabindex="-1" autocomplete="off">
  <p class="meta" id="al-msg"></p><div class="acoes"><button class="btn pri" value="ok">Quero receber</button><button class="btn" value="x" formnovalidate>Cancelar</button></div></form>`;
  document.body.append(d); d.showModal(); d.addEventListener("close", () => d.remove());
  d.querySelector("form").addEventListener("submit", ev => {
    if (ev.submitter?.value !== "ok") return; ev.preventDefault();
    const f = new FormData(ev.target); d.querySelector("#al-msg").textContent = "A enviar…";
    fetch("alerta.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({email: f.get("email"), artistas: lista, z: f.get("z"), website: f.get("website")})}).then(r => r.json())
      .then(r => { if (r.k) guarda("avisos", r.k); if (r.ok) ev.target.innerHTML = `<h2>${r.ja ? "Feito" : "Falta confirmar"}</h2><p>${r.ja ? "Juntámos estes músicos aos teus avisos. Para mudar a lista ou a zona, usa a ligação «gerir avisos» que vem em cada email." : "Enviámos-te um email. Abre a ligação que lá está para ligar os avisos (vê também no spam)."}</p><div class="acoes"><button class="btn pri" value="x">Fechar</button></div>`; else d.querySelector("#al-msg").textContent = r.erro || "Não foi possível."; })
      .catch(() => { d.querySelector("#al-msg").textContent = "Não foi possível. Tenta outra vez."; });
  });
}
function novaData(a) {
  const v = A[a], d = document.createElement("dialog");
  d.innerHTML = `<form method="dialog"><h2>Acrescentar um concerto</h2><p class="meta">${esc(v.n)} · aparece no site depois de visto pela equipa. O email não é publicado.</p>
  <label>Data<input type="date" name="d" required min="${somar(0)}"></label><label>Hora<input name="h" placeholder="21h30"></label>
  <label>Sala ou local<input name="sala" required></label><label>Terra<input name="cidade" required></label>
  <label>Preço<input name="p" placeholder="10 €"></label><label class="chk"><input type="checkbox" name="g"> Entrada livre</label>
  <label>Ligação para bilhetes ou informação<input name="u" type="url" placeholder="https://"></label>
  <label>O teu email<input name="email" type="email" required autocomplete="email"></label><input name="website" class="armadilha" tabindex="-1" autocomplete="off">
  <p class="meta" id="nd-msg"></p><div class="acoes"><button class="btn pri" value="ok">Enviar</button><button class="btn" value="x" formnovalidate>Cancelar</button></div></form>`;
  document.body.append(d); d.showModal(); d.addEventListener("close", () => d.remove());
  d.querySelector("form").addEventListener("submit", ev => {
    if (ev.submitter?.value !== "ok") return; ev.preventDefault();
    const f = new FormData(ev.target);
    const corpo = {artista: a, nome: v.n, quem: "", email: f.get("email"), bio: "", lig: {}, contrato: {}, website: f.get("website"), nota: "Concerto acrescentado pelo formulário rápido",
      concertos: [{d: f.get("d"), h: f.get("h"), sala: f.get("sala"), cidade: f.get("cidade"), p: f.get("p"), g: f.get("g") ? 1 : 0, u: f.get("u")}]};
    fetch("editar.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify(corpo)}).then(r => r.json())
      .then(r => { if (r.ok && r.aplicado) { aviso("Concerto acrescentado"); setTimeout(() => location.reload(), 900); return; } if (r.ok) ev.target.innerHTML = `<h2>Obrigado!</h2><p>O concerto aparece na página depois de visto pela equipa.</p><div class="acoes"><button class="btn pri" value="x">Fechar</button></div>`; else d.querySelector("#nd-msg").textContent = r.erro || "Não foi possível."; })
      .catch(() => { d.querySelector("#nd-msg").textContent = "Não foi possível. Tenta outra vez."; });
  });
}

/* ---------- calendário e partilha ---------- */
// «Adicionar ao calendário»: escolher Google Calendar ou o ficheiro .ics (Apple, Outlook, telemóveis), feito por calendario.php
function calendario(l, d, n) {
  const c = C.find(x => x.l === l && x.d.includes(d) && x.n === n) || {}, s = S[l] || {};
  const m = /(\d{1,2})h(\d{2})?/.exec(c.h || ""), dt = d.replace(/-/g, ""), p2 = v => String(v).padStart(2, "0");
  const datas = m ? `${dt}T${p2(m[1])}${m[2] || "00"}00/${dt}T${p2(Math.min(23, +m[1] + 2))}${m[2] || "00"}00` : `${dt}/${iso(new Date(pd(d).getTime() + 864e5)).replace(/-/g, "")}`;
  const onde = [s.n, s.c && s.c !== s.n ? s.c : ""].filter(Boolean).join(", "), u = c.u || (c.pg ? `https://lagenda.pt/e/${c.pg}.html` : "") || s.web || "";
  const g = "https://calendar.google.com/calendar/render?" + new URLSearchParams({action: "TEMPLATE", text: n, dates: datas, ctz: "Europe/Lisbon", location: onde, details: "Visto no Musitu" + (u ? " · " + u : "")});
  const ics = "/calendario.php?" + new URLSearchParams(Object.fromEntries(Object.entries({n, d, h: c.h || "", o: onde, u}).filter(([, v]) => v)));
  let dl = $("dcal");
  if (!dl) { dl = document.createElement("dialog"); dl.id = "dcal"; dl.className = "folha cal"; document.body.append(dl); dl.addEventListener("click", e => { if (e.target === dl || e.target.closest("a,[data-fecha]")) dl.close(); }); }
  const x = pd(d);
  dl.innerHTML = `<h2>Adicionar ao calendário</h2><p class="meta">${esc(n)} · ${WW[x.getDay()]}, ${x.getDate()} de ${MM[x.getMonth()]}${m ? " · " + esc(m[0]) : ""}</p>
  <div class="cal-op"><a class="btn" href="${esc(g)}" target="_blank" rel="noopener">Google Calendar</a><a class="btn" href="${esc(ics)}">Apple, Outlook e outros</a></div>
  <button class="btn txt" data-fecha>Cancelar</button>`;
  dl.showModal();
}
function partilhar(n, d, s, link) {
  const txt = d ? `${n} · ${pd(d).getDate()} de ${MM[pd(d).getMonth()]}${s ? " · " + s : ""}` : n;
  const url = link && link.trim() ? link.trim() : location.href;
  if (navigator.share) navigator.share({title: n, text: txt, url}).catch(() => {});
  else navigator.clipboard?.writeText(`${txt} ${url}`).then(() => aviso("Copiado. Já podes colar onde quiseres."), () => aviso(url));
}

/* ---------- localização ---------- */
function textoLocal() { const L = st.local; if (!L) return "Todo o país"; return L.lat != null ? `${L.nome || "Perto de ti"} · ${L.km} km` : L.conc || L.dist; }
function abrirLocal() { $("dl-msg").textContent = ""; $("dist").value = st.local?.dist || ""; opConc($("conc"), $("dist").value, "Todo o distrito"); $("conc").value = st.local?.conc || ""; $("lconc").hidden = !$("dist").value; $("km").value = st.local?.km || 50; $("dlocal").showModal(); }
/* concelhos: o de cada sala vem do nome da terra ou, se não bater com nenhum, do centro de concelho mais perto */
let CONC = {};  // concelho → distrito
const FREG = {Lisboa: "Ajuda,Alcântara,Alvalade,Areeiro,Arroios,Avenidas Novas,Beato,Belém,Benfica,Campo de Ourique,Campolide,Carnide,Estrela,Lumiar,Marvila,Misericórdia,Olivais,Parque das Nações,Penha de França,Santa Clara,Santa Maria Maior,Santo António,São Domingos de Benfica,São Vicente,Campo Grande,Chiado,Baixa,Bairro Alto,Alfama,Graça,Cais do Sodré,Saldanha",
  Porto: "Bonfim,Campanhã,Paranhos,Ramalde,Aldoar,Foz do Douro,Nevogilde,Lordelo do Ouro,Massarelos,Cedofeita,Santo Ildefonso,Sé,Miragaia,São Nicolau,Vitória,Ribeira,Boavista"};
let ATIVOS = new Set();  // concelhos com concertos
let SALAS = {};  // endereço da sala → chaves de S (a mesma sala pode vir de várias fontes)
function concelhos(lista) {
  const porNome = {}; for (const [n, lat, lon] of lista) porNome[norm(n)] = [n, lat, lon];
  const freg = {}; for (const [c, t] of Object.entries(FREG)) for (const f of t.split(",")) freg[norm(f)] = c;
  const conta = {};
  for (const s of Object.values(S)) {
    if (!s) continue;
    const c = norm(s.c).replace(/\s*\(.*\)$/, ""), n = norm(s.n).split(",").pop().trim();
    let r = (freg[c] && (!s.dist || s.dist === freg[c]) ? freg[c] : "") || porNome[c]?.[0] || porNome[n]?.[0] || porNome[norm(s.n)]?.[0] || "";
    if (!r && s.lat) { let md = 1e9; for (const [k, lat, lon] of lista) { const d = hv([s.lat, s.lon], [lat, lon]); if (d < md) { md = d; r = k; } } if (md > 40) r = ""; }
    s.conc = r;
    if (r && s.dist) { const o = conta[r] ||= {}; o[s.dist] = (o[s.dist] || 0) + 1; }
  }
  for (const [c, o] of Object.entries(conta)) CONC[c] = Object.entries(o).sort((a, b) => b[1] - a[1])[0][0];
  for (const s of Object.values(S)) if (s && !s.dist && CONC[s.conc]) s.dist = CONC[s.conc];
  ATIVOS = new Set(Object.entries(S).filter(([l, s]) => s?.conc && porSala[l]).map(([, s]) => s.conc));
  // salas a sério (não só o nome de uma terra) com endereço próprio /sala/<nome>-<concelho>, como seo_sala_slug() em seo.php
  SALAS = {};
  for (const [l, s] of Object.entries(S)) {
    if (!s) continue; const n = norm((s.n || "").trim());
    if (!n || porNome[n] || n === norm(s.c) || n === norm(s.dist)) { s.ss = ""; continue; }
    const a = slugT(s.n.replace(/\s*\([^)]*\)\s*$/, "")), b = slugT(s.conc || s.dist || "");
    s.ss = !a || a === b ? "" : b && !`-${a}-`.includes(`-${b}-`) ? `${a}-${b}` : a;
    if (s.ss) (SALAS[s.ss] ||= []).push(l);
  }
}
const opConc = (el, dist, todos) => { el.innerHTML = `<option value="">${todos}</option>` + Object.keys(CONC).filter(c => CONC[c] === dist && ATIVOS.has(c)).sort((a, b) => a.localeCompare(b, "pt")).map(c => `<option>${esc(c)}</option>`).join(""); };
/* endereço partilhável: #agenda?distrito=Porto&concelho=Matosinhos&quando=fds */
function lerEndereco() {
  const i = location.hash.indexOf("?"); if (i < 0) return;
  const p = new URLSearchParams(location.hash.slice(i + 1)), q = p.get("quando"), igual = (a, b) => norm(a) === norm(b);
  if (q) st.quando = q;
  const c = p.get("concelho") && Object.keys(CONC).find(k => igual(k, p.get("concelho"))), d = p.get("distrito") && Object.values(CONC).find(k => igual(k, p.get("distrito")));
  if (c) st.local = {dist: CONC[c], conc: c, km: 50}; else if (d) st.local = {dist: d, km: 50}; else if (p.has("distrito")) st.local = null;
  guardaFiltros();
}
function escreverEndereco() {
  const v = location.hash.slice(1).split("?")[0]; if (!["agenda", "mapa"].includes(v)) return;
  const p = new URLSearchParams(); const L = st.local;
  if (L && L.lat == null && L.dist) { p.set("distrito", L.dist); if (L.conc) p.set("concelho", L.conc); }
  if (st.quando !== "7") p.set("quando", st.quando);
  const h = "#" + v + (p.toString() ? "?" + p : ""); if (h !== location.hash) history.replaceState(null, "", h);
}
function ligarLocal() {
  $("blocal").onclick = abrirLocal;
  $("bperto").onclick = ev => {
    ev.preventDefault();
    if (!navigator.geolocation) { $("dl-msg").textContent = "Este navegador não indica a localização. Escolhe um distrito."; return; }
    $("dl-msg").textContent = "A procurar onde estás…";
    navigator.geolocation.getCurrentPosition(p => { st.local = {lat: p.coords.latitude, lon: p.coords.longitude, km: +$("km").value, nome: "Perto de ti"}; guardaFiltros(); $("dlocal").close(); atualizarTopo(); rota(); },
      () => { $("dl-msg").textContent = "Não foi possível saber onde estás. Escolhe um distrito na lista."; }, {timeout: 10000});
  };
  $("dlocal").addEventListener("close", () => {
    if ($("dlocal").returnValue !== "ok") return;
    const dsel = $("dist").value;
    if (dsel) st.local = {dist: dsel, conc: $("conc").value || undefined, km: +$("km").value};
    else if (st.local && st.local.lat != null) st.local.km = +$("km").value;
    else st.local = null;
    guardaFiltros(); atualizarTopo(); rota();
  });
}
function atualizarTopo() {
  $("local-txt").textContent = textoLocal();
  for (const b of $("quando").querySelectorAll("button")) b.setAttribute("aria-pressed", b.dataset.v === st.quando);
  const dia = /^\d{4}-/.test(st.quando); $("ldia").toggleAttribute("data-on", dia); $("fdia").value = dia ? st.quando : "";
  if (dia) { const x = pd(st.quando), r = rotuloDia(st.quando); $("tdia").textContent = `${r === WW[x.getDay()] ? W[x.getDay()] : r}, ${x.getDate()} ${M[x.getMonth()]}`; } else $("tdia").textContent = "Escolher dia";
  const L = st.local, perto = !!(L && L.lat != null);
  $("fdist").value = !perto && L?.dist || ""; $("fdist").toggleAttribute("data-on", !perto && !!L?.dist);
  opConc($("fconc"), $("fdist").value, "Todo o distrito"); $("fconc").hidden = !$("fdist").value; $("fconc").value = !perto && L?.conc || ""; $("fconc").toggleAttribute("data-on", !perto && !!L?.conc);
  $("fperto").setAttribute("aria-pressed", perto);
  escreverEndereco();
  $("bgratis").setAttribute("aria-pressed", st.gratis); $("estilo").value = st.estilo;
}

/* ---------- pesquisa ---------- */
let idxBusca = [];
function sugerir() {
  const q = norm($("q").value.trim());
  if (q.length < 2) { $("sug").hidden = true; $("q").setAttribute("aria-expanded", "false"); return; }
  const r = [];
  for (const it of idxBusca) { const p = it.k.indexOf(q); if (p >= 0) r.push([p === 0 || it.k[p - 1] === " " ? 0 : 1, it.peso, it]); if (r.length > 400) break; }
  r.sort((a, b) => a[0] - b[0] || b[1] - a[1]);
  $("sug").innerHTML = r.slice(0, 8).map(([, , it], i) => `<a href="${it.h}" role="option" class="${i ? "" : "on"}"><span>${esc(it.n)}</span><small>${esc(it.t)}</small></a>`).join("") || `<a href="#artistas"><span>Sem resultados para «${esc($("q").value)}»</span></a>`;
  $("sug").hidden = false; $("q").setAttribute("aria-expanded", "true");
}

/* ---------- página inicial: os músicos em círculos, um por género ---------- */
let GEN = null;
function generos() {
  if ($("v-generos").dataset.feito) return agoraConc();
  Promise.all([GEN ||= fetch("data/generos.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({})), carregaOrd()]).then(([g, O]) => {
    if ($("v-generos").dataset.feito) return;
    $("v-generos").dataset.feito = 1;
    $("v-generos").innerHTML = `<div class="ini"><div id="ini-gen"></div><aside id="ini-conc" aria-label="Próximos concertos"></aside></div>`;
    Indice.desenhar($("ini-gen"), A, g, new Set(Object.keys(porArt).filter(k => porArt[k].length)), s => "#a-" + s, O);
    agoraConc();
  });
}
/* ao lado dos géneros: os próximos concertos (hoje, fim de semana, 7 dias), com a zona escolhida */
let quandoIni = "hoje";
function agoraConc() {
  const el = $("ini-conc"); if (!el) return;
  const base = q => filtrar({quando: q, gratis: false, estilo: ""});
  let r = base(quandoIni);
  const N = {hoje: "hoje", fds: "este fim de semana", 7: "nos próximos 7 dias"}, max = 14;
  const dists = [...new Set(Object.values(S).map(s => s.dist).filter(Boolean))].sort((a, b) => a.localeCompare(b, "pt"));
  const L = st.local, distSel = L && L.lat == null ? L.dist || "" : "", perto = !!(L && L.lat != null);
  const dia = d => { const x = pd(d); return quandoIni === "hoje" ? "" : `${rotuloDia(d) === "Amanhã" ? "Amanhã" : W[x.getDay()][0].toUpperCase() + W[x.getDay()].slice(1)} ${x.getDate()}`; };
  const hora = c => ((/^(\d{1,2}h(\d{2})?)/.exec(c.h || "") || [])[1] || "").replace(/h00$/, "h");
  const linha = ({c, s, d, dist}) => `<a class="pc-cart" href="#e-${esc(c.id)}"><span class="pc-d">${quandoIni === "hoje" ? (hora(c) || "Hoje") : dia(d)}</span><b>${esc(c.n)}</b><span>${esc(s.n)}${s.c && s.c !== s.n ? " · " + esc(s.c) : ""}${dist != null ? ` · ${dist < 1 ? "aqui" : Math.round(dist) + " km"}` : ""}</span></a>`;
  if (perto && quandoIni === "hoje") r = r.sort((a, b) => a.dist - b.dist);  // hoje: o mais perto primeiro
  const u = unicos(r);
  const mais = perto && L.km < 150 ? Math.min(150, L.km < 50 ? 50 : L.km * 2) : 0;
  el.innerHTML = `<div class="pc"><h2><span>${u.length}</span> ${u.length === 1 ? "concerto" : "concertos"} ${N[quandoIni]}${perto ? ` <small>a menos de ${L.km} km de ti</small>` : ""}</h2>
    <div class="pc-f1">${[["hoje", "Hoje"], ["fds", "Fim de semana"], ["7", "7 dias"]].map(([k, t]) => `<button data-iq="${k}" aria-pressed="${k === quandoIni}">${t}</button>`).join("")}
    <button id="ini-perto" class="pc-perto" aria-pressed="${perto}"><svg><use href="#i-pin"/></svg>Perto de mim</button>
    <select id="ini-dist" aria-label="Distrito"><option value="">${perto ? "Escolher distrito" : "Todo o país"}</option>${dists.map(d => `<option${d === distSel ? " selected" : ""}>${esc(d)}</option>`).join("")}</select></div>
    <div class="pc-lista">${u.slice(0, max).map(linha).join("") || `<p class="pc-vazio">Nada marcado${perto ? ` a menos de ${L.km} km` : distSel ? " em " + esc(distSel) : ""}. ${mais ? `<button class="pc-alargar" data-km="${mais}">Ver até ${mais} km</button>` : "Experimenta outra data ou todo o país."}</p>`}</div>
    <div class="pc-pe">${u.length ? `<a class="pc-todos" href="#agenda" data-q="${quandoIni}">Ver ${u.length > max ? "todos os " + u.length : "na agenda"}<svg><use href="#i-seta"/></svg></a>` : ""}<a class="pc-todos" href="#semana">Esta semana em Portugal<svg><use href="#i-seta"/></svg></a><a class="pc-todos" href="#festivais">Festivais<svg><use href="#i-seta"/></svg></a><a class="pc-todos" href="#lancamentos">Lançamentos novos<svg><use href="#i-seta"/></svg></a></div></div>`;
  el.querySelector(".pc-f1").onclick = e => { const b = e.target.closest("[data-iq]"); if (b) { quandoIni = b.dataset.iq; agoraConc(); } };
  $("ini-dist").onchange = e => { st.local = e.target.value ? {dist: e.target.value, km: 50} : null; guardaFiltros(); atualizarTopo(); agoraConc(); };
  $("ini-perto").onclick = () => { if (perto) { st.local = null; guarda("perto-auto", "nao"); guardaFiltros(); atualizarTopo(); agoraConc(); } else { $("ini-perto").textContent = "A procurar…"; guarda("perto-auto", ""); pedirPerto(30, agoraConc, agoraConc); } };
  el.querySelector(".pc-alargar")?.addEventListener("click", e => { st.local.km = +e.target.dataset.km; guardaFiltros(); atualizarTopo(); agoraConc(); });
}
/* «Perto de mim»: pede a localização (só quando se toca no botão) */
function pedirPerto(km, ok, falhou) {
  if (!navigator.geolocation) { aviso("Este navegador não indica a localização. Escolhe um distrito."); return falhou?.(); }
  navigator.geolocation.getCurrentPosition(p => { st.local = {lat: p.coords.latitude, lon: p.coords.longitude, km, nome: "Perto de ti"}; guardaFiltros(); atualizarTopo(); ok?.(); },
    () => { aviso("Não foi possível saber onde estás. Escolhe um distrito."); falhou?.(); }, {timeout: 10000, maximumAge: 6e5});
}
/* quem já deu a localização ao site antes: a faixa abre logo com o que há perto */
function pertoSozinho() {
  if (st.local || le("perto-auto", "") === "nao" || !navigator.permissions) return;
  navigator.permissions.query({name: "geolocation"}).then(r => { if (r.state === "granted" && !st.local) pedirPerto(30, agoraConc); }).catch(() => {});
}

/* ---------- aplicação: instalar no ecrã inicial e notificações sem email ---------- */
const IOS = /iPhone|iPad|iPod/.test(navigator.userAgent) || navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1;
const INSTALADA = matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
let pedidoInstalar = null;
addEventListener("beforeinstallprompt", e => { e.preventDefault(); pedidoInstalar = e; mostrarInstalar(); });
addEventListener("appinstalled", () => { pedidoInstalar = null; guarda("instalada", 1); mostrarInstalar(); });
function mostrarInstalar() { const b = $("binstalar"); if (b) b.hidden = INSTALADA || le("instalada", 0) || !(pedidoInstalar || IOS); }
function instalar() {
  if (pedidoInstalar) { pedidoInstalar.prompt(); pedidoInstalar.userChoice.finally(() => { pedidoInstalar = null; mostrarInstalar(); }); return; }
  const d = document.createElement("dialog"); d.className = "folha";
  d.innerHTML = `<form method="dialog"><h2>Instalar o Musitu</h2>${IOS
    ? `<ol class="passos"><li>No Safari, toca em <b>Partilhar</b> (o quadrado com a seta para cima).</li><li>Escolhe <b>Adicionar ao ecrã principal</b>.</li><li>Abre o Musitu a partir do ícone. Aí já podes ligar as notificações.</li></ol>`
    : `<p class="meta">No menu do navegador, escolhe <b>Instalar aplicação</b> ou <b>Adicionar ao ecrã principal</b>.</p>`}
    <div class="acoes"><button class="btn pri" value="x">Percebi</button></div></form>`;
  document.body.append(d); d.showModal(); d.addEventListener("close", () => d.remove());
}
// no iPhone as notificações só funcionam com o Musitu instalado no ecrã principal
const pushPossivel = () => "serviceWorker" in navigator && "PushManager" in window && "Notification" in window && (location.protocol === "https:" || location.hostname === "localhost") || IOS && !INSTALADA;
function convitePush() {
  if (!pushPossivel()) return "";
  const ligado = le("push", "") && Notification.permission === "granted";
  const txt = IOS && !INSTALADA ? "No iPhone, instala primeiro o Musitu no ecrã principal. Depois liga aqui as notificações." : ligado ? "Estão ligadas neste aparelho. Os músicos que seguires a partir de agora entram também." : "Recebe uma notificação neste aparelho quando algum destes músicos anunciar um concerto. Sem email.";
  return `<div class="convite" style="margin-top:40px"><div><h2>Notificações</h2><p>${txt}</p></div>${IOS && !INSTALADA ? `<button class="btn pri" data-acao="instalar">Como instalar</button>` : ligado ? `<button class="btn" data-acao="push-fora">Desligar</button>` : `<button class="btn pri" data-acao="push-*">Ligar notificações</button>`}</div>`;
}
const pushPedir = corpo => { const e = le("push", ""); if (!e) return Promise.resolve({}); return fetch("push.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({e, ...corpo})}).then(r => r.json()).then(r => { if (r.fim) guarda("push", ""); return r; }).catch(() => ({})); };
const b64 = s => Uint8Array.from(atob((s + "===".slice((s.length + 3) % 4)).replace(/-/g, "+").replace(/_/g, "/")), c => c.charCodeAt(0));
async function ligarPush() {
  if (IOS && !INSTALADA) return instalar();
  if (!("PushManager" in window)) return aviso("Este navegador não mostra notificações. Usa os avisos por email.");
  if (!seg.filter(x => A[x]).length) return aviso("Segue primeiro um músico");
  try {
    if (await Notification.requestPermission() !== "granted") return aviso("As notificações estão bloqueadas nas definições do navegador.");
    aviso("A ligar…");
    const reg = await navigator.serviceWorker.register("/sw.js").then(() => navigator.serviceWorker.ready);
    const {k} = await fetch("push.php?chave").then(r => r.json());
    let sub = await reg.pushManager.getSubscription();
    if (sub && sub.options?.applicationServerKey && btoa(String.fromCharCode(...new Uint8Array(sub.options.applicationServerKey))) !== btoa(String.fromCharCode(...b64(k)))) { await sub.unsubscribe(); sub = null; }
    sub ||= await reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: b64(k)});
    const r = await fetch("push.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({acao: "ligar", sub: sub.toJSON(), a: seg.filter(x => A[x]), z: distLocal()})}).then(r => r.json());
    if (!r.ok) throw new Error(r.erro || "");
    guarda("push", sub.endpoint); aviso("Notificações ligadas"); rota();
  } catch (x) { aviso(x.message || "Não foi possível ligar as notificações. Tenta outra vez."); }
}
async function desligarPush() {
  await pushPedir({acao: "desligar"}); guarda("push", "");
  try { const s = await (await navigator.serviceWorker.ready).pushManager.getSubscription(); await s?.unsubscribe(); } catch (x) {}
  aviso("Notificações desligadas"); rota();
}

/* ---------- festivais (data/festivais.json, feito por scripts/festivais.py; o servidor tem /festivais e /festival/<nome>) ---------- */
let FES = null;
const carregaFes = () => FES ||= fetch("data/festivais.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({})).then(x => x.f || {});
const fesIF = e => e.d ? [e.d[0], e.d[e.d.length - 1]] : e.dias ? [e.dias[0], e.dias[e.dias.length - 1]] : e.mes ? [e.mes + "-01", e.mes + "-31"] : ["", ""];
function fesEd(f) {
  const h = somar(0), ys = Object.keys(f.ed || {}).sort();
  for (const y of ys) if (fesIF(f.ed[y])[1] >= h) return [y, f.ed[y], true];
  return ys.length ? [ys[ys.length - 1], f.ed[ys[ys.length - 1]], false] : ["", null, false];
}
function fesQuando(e) {
  if (!e) return "";
  const dm = d => `${pd(d).getDate()} de ${MM[pd(d).getMonth()]}`;
  if (e.mes && !e.d && !e.dias) return `${MM[+e.mes.slice(5) - 1]} de ${e.mes.slice(0, 4)}`;
  if (e.dias) { const mesmo = e.dias[0].slice(0, 7) === e.dias[e.dias.length - 1].slice(0, 7), t = e.dias.map(d => mesmo ? String(pd(d).getDate()) : dm(d));
    return t.slice(0, -1).join(", ") + " e " + t[t.length - 1] + (mesmo ? ` de ${MM[pd(e.dias[0]).getMonth()]}` : "") + ` de ${e.dias[0].slice(0, 4)}`; }
  const [i, f] = fesIF(e), y = ` de ${f.slice(0, 4)}`;
  if (i === f) return dm(i) + y;
  const seg = (pd(f) - pd(i)) / 864e5 === 1 ? " e " : " a ";
  return (i.slice(0, 7) === f.slice(0, 7) ? pd(i).getDate() : dm(i)) + seg + dm(f) + y;
}
const fesOnde = f => [f.local, f.terra && !norm(f.local || "").includes(norm(f.terra)) ? f.terra : ""].filter(Boolean).join(", ");
function fesConcertos(f, e) {
  const nt = t => " " + norm(t).replace(/[^a-z0-9&]+/g, " ").trim() + " ";
  let termos = f.busca || []; const n = nt(f.n).trim();
  if (!termos.length && n.length >= 8 && n.includes(" ")) termos = [n];
  if (!termos.length) return [];
  const [i, fim] = e ? fesIF(e) : ["", ""], h = somar(0);
  const ini = i ? iso(new Date(pd(i).getTime() - 864e5)) : "", fi = fim ? iso(new Date(pd(fim).getTime() + 864e5)) : "";
  return C.filter(c => termos.some(q => nt(c.n).includes(" " + nt(q).trim() + " ")) && c.d.some(d => d >= h && (!ini || (d >= ini && d <= fi))))
    .flatMap(c => c.d.filter(d => d >= h && (!ini || (d >= ini && d <= fi))).slice(0, 1).map(d => ({c, s: S[c.l] || {}, d, dist: null}))).sort((x, y) => x.d.localeCompare(y.d));
}
const fesNome = ([n, a]) => a && A[a] ? `<a href="#a-${esc(a)}">${esc(n)}</a>` : esc(n);
function festivais() {
  carregaFes().then(F => {
    if (location.hash !== "#festivais") return;
    const prox = [], sem = [];
    for (const [k, f] of Object.entries(F)) { const [y, e, p] = fesEd(f); p ? prox.push([k, f, y, e]) : sem.push([k, f]); }
    prox.sort((a, b) => fesIF(a[3])[0].localeCompare(fesIF(b[3])[0]));
    const anos = [...new Set(prox.map(x => x[2]))].slice(0, 2);
    let mes = "", h = "";
    for (const [k, f, y, e] of prox) {
      const m = fesIF(e)[0].slice(0, 7);
      if (m !== mes) { h += `${mes ? "</div>" : ""}<h2>${MM[+m.slice(5) - 1][0].toUpperCase() + MM[+m.slice(5) - 1].slice(1)} de ${m.slice(0, 4)}</h2><div class="fes-l">`; mes = m; }
      const pt = (e.cartaz || []).filter(x => x[1] && A[x[1]]);
      h += `<a class="fes" href="#f-${esc(k)}"><b>${esc(f.n)}</b><span>${esc(fesQuando(e))}${fesOnde(f) ? " · " + esc(fesOnde(f)) : ""}</span>${pt.length ? `<span class="fes-pt">${pt.slice(0, 4).map(x => esc(A[x[1]].n)).join(", ")}${pt.length > 4 ? ` e mais ${pt.length - 4}` : ""}</span>` : ""}</a>`;
    }
    $("v-festivais").innerHTML = `<div class="ficha"><div class="cab"><div><h1>Festivais${anos.length ? " " + anos.join(" e ") : ""}</h1><p class="meta">${prox.length} festivais de música em Portugal com datas anunciadas. Por baixo de cada um, os músicos portugueses do cartaz.</p></div></div>
      ${h}${mes ? "</div>" : ""}${sem.length ? `<h2>Datas por anunciar</h2><p class="meta">${sem.map(([k, f]) => `<a href="#f-${esc(k)}">${esc(f.n)}</a>`).join(" · ")}</p>` : ""}</div>`;
  });
}
function festival(k) {
  carregaFes().then(F => {
    if (location.hash !== "#f-" + k) return;
    const f = F[k]; if (!f) { location.hash = "festivais"; return; }
    const [y, e, p] = fesEd(f), cart = e?.cartaz || [], r = fesConcertos(f, e);
    // portugueses: os do cartaz e os dos concertos do festival já na agenda
    const pt = [...new Set([...cart.filter(x => x[1] && A[x[1]]).map(x => x[1]), ...r.flatMap(x => x.c.ar || []).filter(a => A[a])])];
    const onde = [f.local, f.terra ? `<a href="#t-${esc(slugT(f.terra))}">${esc(f.terra)}</a>` : ""].filter(Boolean).join(", ");
    const pd0 = e?.por_dia ? Object.entries(e.por_dia) : [], nosDias = new Set(pd0.flatMap(([, ns]) => ns.map(x => x[0]))), resto = cart.filter(x => !nosDias.has(x[0]));
    const fontes = (e?.fontes || []).map(u => { try { return `<a href="${esc(u)}" target="_blank" rel="noopener nofollow">${esc(new URL(u).hostname.replace(/^www\./, ""))}</a>`; } catch (x) { return ""; } }).filter(Boolean);
    $("v-festival").innerHTML = `<div class="ficha"><a class="volta" href="#festivais">← Festivais</a><div class="cab"><div><h1>${esc(f.n)}${p ? " " + y : ""}</h1>
      <p class="meta">${e ? (p ? esc(fesQuando(e)) : "Última edição anunciada: " + esc(fesQuando(e))) : "Datas da próxima edição por anunciar"}${onde ? " · " + onde : ""}${f.desde ? ` · desde ${f.desde}` : ""}</p></div></div>
      <div class="botoes">${f.site ? `<a class="btn pri" href="${esc(f.site)}" target="_blank" rel="noopener">Site oficial e bilhetes</a>` : ""}<button class="btn" data-part="${esc(f.n)}||${esc(e ? fesQuando(e) : "")}|${esc(location.origin + "/festival/" + k)}"><svg><use href="#i-part"/></svg>Partilhar</button></div>
      ${pt.length ? `<h2>Músicos portugueses no cartaz</h2><div class="grelha">${pt.map(a => cartao(a, (porArt[a] || []).length ? `${porArt[a].length} ${porArt[a].length === 1 ? "concerto marcado" : "concertos marcados"}` : A[a].terra || "")).join("")}</div>` : ""}
      ${pd0.length ? `<h2>Cartaz${y ? " " + y : ""}</h2>${pd0.map(([d, ns]) => `<h3 class="fes-dia">${WW[pd(d).getDay()][0].toUpperCase() + WW[pd(d).getDay()].slice(1)}, ${pd(d).getDate()} de ${MM[pd(d).getMonth()]}</h3><p class="fes-c">${ns.map(fesNome).join(" · ")}</p>`).join("")}${resto.length ? `<h3 class="fes-dia">Dia por anunciar</h3><p class="fes-c">${resto.map(fesNome).join(" · ")}</p>` : ""}`
        : cart.length ? `<h2>Cartaz${y ? " " + y : ""}</h2><p class="fes-c">${cart.map(fesNome).join(" · ")}</p>` : p ? `<div class="vazio">O cartaz ainda não foi anunciado. Esta página atualiza-se sozinha quando sair.</div>` : ""}
      ${r.length ? `<h2>Na agenda (${r.length})</h2>${r.map(x => bilhete(x, true)).join("")}` : ""}
      ${fontes.length ? `<p class="credito" style="margin-top:28px">Datas e cartaz anunciados: ${fontes.join(" · ")}. Podem mudar: confirma no site do festival antes de comprar bilhete.</p>` : ""}
      ${f.wp ? `<p class="credito"><a href="${esc(wpUrl(f.wp))}" target="_blank" rel="noopener">${esc(f.n)} na Wikipédia</a></p>` : ""}</div>`;
  });
}
/* na página do músico: os festivais onde vai tocar */
function festivaisDe(a) {
  carregaFes().then(F => {
    if (location.hash !== "#a-" + a || !$("fest")) return;
    const r = Object.entries(F).map(([k, f]) => [k, f, ...fesEd(f)]).filter(([, , , e, p]) => p && (e.cartaz || []).some(x => x[1] === a)).sort((x, y) => fesIF(x[3])[0].localeCompare(fesIF(y[3])[0]));
    if (r.length) $("fest").innerHTML = `<h2>Festivais</h2><div class="fes-l">${r.map(([k, f, y, e]) => `<a class="fes" href="#f-${esc(k)}"><b>${esc(f.n)} ${y}</b><span>${esc(fesQuando(e))}${fesOnde(f) ? " · " + esc(fesOnde(f)) : ""}</span></a>`).join("")}</div>`;
  });
}

/* ---------- rotas ---------- */
function rota() {
  if (location.hash === "#perto") { history.replaceState(null, "", "#agenda"); rota(); return pedirPerto(st.local?.lat != null ? st.local.km : 30, rota); }
  const h = location.hash.slice(1).split("?")[0] || "inicio";
  const v = h === "top" || h.startsWith("top-") ? "top" : h.startsWith("a-") ? "artista" : h.startsWith("s-") ? "sala" : h.startsWith("e-") ? "evento" : h.startsWith("t-") || h === "terras" ? "terra" : h.startsWith("f-") ? "festival" : h === "ir" || h.startsWith("ir-") ? "ir" : h === "concertos" ? "inicio" : (["agenda", "mapa", "artistas", "seguidos", "contratar", "semana", "lancamentos", "festivais", "este"].includes(h) ? h : "generos");
  if (v === "artista" && !A[h.slice(2)] && AL[h.slice(2)]) return location.replace("#a-" + AL[h.slice(2)]);  // página junta a outra
  for (const s of document.querySelectorAll(".vista")) s.hidden = s.id !== "v-" + v;
  for (const a of $("nav").children) a.classList.toggle("on", a.getAttribute("href") === "#" + (v === "artista" || v === "contratar" || v === "terra" || v === "top" || v === "lancamentos" || v === "este" ? "artistas" : ["sala", "evento", "agenda", "inicio", "semana", "festivais", "festival", "ir"].includes(v) ? "concertos" : v === "generos" ? "inicio" : v));
  $("filtros").hidden = !["agenda", "mapa"].includes(v); escreverEndereco();
  if (v === "contratar") { location.replace("/programadores"); return; }
  if (v === "generos") generos(); else if (v === "inicio") inicio(); else if (v === "evento") evento(h.slice(2)); else if (v === "agenda") agenda(); else if (v === "mapa") vistaMapa(); else if (v === "artistas") artistas(); else if (v === "seguidos") seguidos(); else if (v === "contratar") contratar(); else if (v === "semana") semana(); else if (v === "festivais") festivais(); else if (v === "festival") festival(h.slice(2)); else if (v === "lancamentos") lancamentos(); else if (v === "terra") terra(h === "terras" ? "" : h.slice(2)); else if (v === "artista") ficha(h.slice(2)); else if (v === "top") rankings(h); else if (v === "sala") sala(h.slice(2));  // «este» é desenhada por assets/este.js
  if (v === "seguidos" && !LIGOK) carregaLig().then(() => { if (location.hash.startsWith("#seguidos")) rota(); });  // «Apoia os teus» precisa das ligações (Bandcamp)
  try { window.Tu?.vista(v, h); } catch (e) { console.error(e); }
  try { window.Este?.vista(v, h); } catch (e) { console.error(e); }
  try { window.Ir?.vista(v, h); } catch (e) { console.error(e); }  // assets/ir.js: ferramentas para ir a concertos (#ir)
}
function ligar() {
  $("fdia").min = somar(0);
  $("fdia").addEventListener("change", () => { if (!$("fdia").value) return; st.quando = $("fdia").value; dias = 10; guardaFiltros(); atualizarTopo(); rota(); });
  $("ldia").addEventListener("click", e => { if (e.target === $("fdia")) { try { $("fdia").showPicker(); e.preventDefault(); } catch (x) {} } });
  $("fdist").onchange = () => { const d = $("fdist").value; st.local = d ? {dist: d, km: 50} : null; dias = 10; guardaFiltros(); atualizarTopo(); rota(); };
  $("fconc").onchange = () => { st.local = {dist: $("fdist").value, conc: $("fconc").value || undefined, km: 50}; dias = 10; guardaFiltros(); atualizarTopo(); rota(); };
  $("fperto").onclick = () => { if (st.local?.lat != null) { st.local = null; guardaFiltros(); atualizarTopo(); rota(); } else abrirLocal(); };
  $("dist").onchange = () => { opConc($("conc"), $("dist").value, "Todo o distrito"); $("lconc").hidden = !$("dist").value; };
  $("quando").addEventListener("click", e => { const b = e.target.closest("button"); if (!b) return; st.quando = b.dataset.v; dias = 10; guardaFiltros(); atualizarTopo(); rota(); });
  $("bgratis").onclick = () => { st.gratis = !st.gratis; guardaFiltros(); atualizarTopo(); rota(); };
  $("estilo").onchange = () => { st.estilo = $("estilo").value; guardaFiltros(); rota(); };
  $("mais").onclick = () => { dias += 10; agenda(); };
  $("mais-art").onclick = () => { limArt += 240; artistas(); };
  $("so-datas").onchange = () => { limArt = 120; artistas(); };
  $("o-art").onclick = e => { const b = e.target.closest("[data-ordem]"); if (!b) return; ordemArt = b.dataset.ordem; guarda("ordem-art", ordemArt); limArt = 120; artistas(); };
  $("q").addEventListener("input", sugerir);
  $("q").addEventListener("keydown", e => { if (e.key === "Enter") { const a = $("sug").querySelector("a"); if (a) { location.hash = a.getAttribute("href"); $("sug").hidden = true; $("q").value = ""; $("q").blur(); } } if (e.key === "Escape") $("sug").hidden = true; });
  $("sug").addEventListener("click", () => { $("sug").hidden = true; $("q").value = ""; });
  document.addEventListener("click", e => {
    if (!e.target.closest(".busca")) $("sug").hidden = true;
    const s = e.target.closest("[data-seg]"); if (s) return alternar(s.dataset.seg);
    const c = e.target.closest("[data-cal]"); if (c) return calendario(...c.dataset.cal.split("|"));
    const p = e.target.closest("[data-part]"); if (p) return partilhar(...p.dataset.part.split("|"));
    const q = e.target.closest("[data-q]"); if (q) { const k = q.dataset.q; st.gratis = k === "gratis"; st.estilo = ""; st.quando = k === "gratis" ? "30" : k; dias = 10; guardaFiltros(); atualizarTopo(); }
    const ac = e.target.closest("[data-acao]");
    const av2 = ac?.dataset.acao || "";
    if (av2.startsWith("push-")) { const x = av2.slice(5); if (x !== "*" && A[x] && !segue(x)) alternar(x); ligarPush(); return; }
    if (av2 === "push-fora") { desligarPush(); return; }
    if (av2 === "instalar") { e.preventDefault(); instalar(); return; }
    if (av2.startsWith("email-")) { pedirAvisos(av2.slice(6) === "*" ? seg.filter(x => A[x]) : [av2.slice(6)]); return; }
    if (av2.startsWith("widget-")) { const x = av2.slice(7); copiar(`<iframe src="${location.origin}/agenda.php?a=${x}&f=html" title="Concertos de ${A[x].n}" style="width:100%;max-width:560px;height:420px;border:0"></iframe>`, "Código copiado. Cola-o no teu site."); return; }
    if (av2.startsWith("curto-")) { copiar(`${location.origin}/${av2.slice(6)}`, "Endereço copiado"); return; }
    if (av2.startsWith("data-")) { novaData(av2.slice(5)); return; }
    if (av2.startsWith("entrar-")) { e.preventDefault(); entrar(av2.slice(7)); return; } if (ac) { if (ac.dataset.acao === "alargar") { st.quando = "tudo"; st.gratis = false; st.estilo = ""; guardaFiltros(); atualizarTopo(); rota(); } else abrirLocal(); }
  });
  addEventListener("hashchange", () => { if (location.hash.includes("?")) { lerEndereco(); atualizarTopo(); } rota(); scrollTo(0, 0); });
  ligarLocal();
}

/* ---------- altura do topo, para os títulos dos dias encostarem aos filtros ---------- */
const medir = () => { const t = document.querySelector(".topo").offsetHeight, f = $("filtros").hidden ? 0 : $("filtros").offsetHeight;
  document.documentElement.style.setProperty("--topo", t + "px"); document.documentElement.style.setProperty("--cab", (t + f) + "px"); };
new ResizeObserver(medir).observe(document.body); addEventListener("hashchange", () => setTimeout(medir, 0));

/* ---------- ponte para assets/tu.js («tu e os teus músicos»): lê o estado sem o copiar ---------- */
window.MU = {get A() { return A; }, get C() { return C; }, get S() { return S; }, get seg() { return seg; }, get st() { return st; }, get EU() { return EU; }, get ED() { return ED; },
  esc, pd, iso, norm, hv, somar, M, MM, W, WW, FOTO, retrato, cartao, bilhete, proximas, segue, alternar, rotuloDia, aviso, copiar, le, guarda, meuId, distLocal, alin,
  convitePush: () => convitePush(), pushPossivel: () => pushPossivel(), carregaOrd: () => Promise.all([carregaOrd(), carregaLig()]).then(([o]) => o), generosJ: () => GEN ||= fetch("data/generos.json", {cache: "no-cache"}).then(r => r.ok ? r.json() : {}).catch(() => ({})), rota: () => rota(), sincAvisos: x => sincAvisos(x), pushPedir: x => pushPedir(x)};

/* ---------- arranque ---------- */
const json = u => fetch(u, {cache: u.endsWith(".php") ? "no-store" : "default"}).then(r => r.ok ? r.json() : null).catch(() => null);
// os músicos vêm em duas partes: o essencial agora, as ligações (site, redes, MusicBrainz…) depois de a página aparecer
// (a abrir diretamente a página de um músico, as ligações pedem-se já, ao mesmo tempo que o resto)
const LIGJA = location.hash.startsWith("#a-") || /^\/[a-z0-9-]+\/?$/.test(location.pathname) && !/^\/(perto|semana|festivais|lancamentos|este|ir|combinar\/[a-z0-9]+)\/?$/.test(location.pathname) ? json("data/artistas_lig.json") : null;
const carregaLig = () => LIG ||= (LIGJA || json("data/artistas_lig.json")).then(x => { for (const [k, v] of Object.entries(x || {})) { const a = A[k]; if (!a) continue;
  for (const [c, y] of Object.entries(v)) if (a[c] === undefined) a[c] = y; if (v.mb) PORMB[v.mb] = k; if (v.q) PORQ[v.q] = k; } LIGOK = true; });
if (location.pathname === "/" && ["", "#inicio", "#generos"].includes(location.hash)) { carregaGen(); carregaOrd(); }  // a página inicial precisa deles: pedem-se já, ao mesmo tempo
Promise.all([json("data/concelhos.json"), json("data/concertos.json"), json("data/artistas_app.json"), json("data/concertos_musicos.json"), json("edicoes.php"), json("data/concertos_fontes.json")]).then(async ([dco, dc, da, dm, de, df]) => {
  if (!dc || !da) throw 0;
  C = dc.concertos; S = dc.salas; A = da.artistas; AL = da.alias || {}; CATS = dc.cats;
  for (const c of C) c.vf ||= dc.gerado; if (dm) for (const c of dm.concertos) c.vf ||= dm.gerado; if (df) for (const c of df.concertos) c.vf ||= df.gerado;
  // agendas das câmaras e outras fontes: só entram os que o Lagenda ainda não tem (mesmo dia e mesmo nome)
  // o mesmo concerto de duas fontes: se uma diz que foi cancelado ou mudou de data, fica dito; confirmado = o mais recente
  const herda = (fica, sai) => { if (sai.x && !fica.x) { fica.x = sai.x; fica.xq = sai.xq || sai.f; } if (sai.dm && !fica.dm) fica.dm = sai.dm; if ((sai.vf || "") > (fica.vf || "")) fica.vf = sai.vf; };
  if (df) { const ja = new Map(C.flatMap(c => c.d.map(d => [d + "|" + norm(c.n).replace(/[^a-z0-9]/g, "").slice(0, 22), c])));
    for (const c of df.concertos) { const k = c.d[0] + "|" + norm(c.n).replace(/[^a-z0-9]/g, "").slice(0, 22); if (ja.has(k)) { herda(ja.get(k), c); continue; } if (!df.salas[c.l]) continue; ja.set(k, c); S[c.l] = df.salas[c.l]; C.push(c); } }
  // ligar concertos a músicos pelo nome: nomes de várias palavras em qualquer parte do título;
  // nomes de uma só palavra («Duarte», «Ferreira») só quando o título começa por eles, para não apanhar outros
  // (índice pelas 3 primeiras letras: dá o mesmo que testar cada nome em cada concerto, mas sem 15 milhões de testes no arranque)
  const ux = new Map(), um = new Map(), al = ch => ch >= "a" && ch <= "z" || ch >= "0" && ch <= "9", ordem = new Map();
  Object.entries(A).forEach(([k, v]) => { if (v.fim) return; const n = norm(v.n).trim(); if (n.length < 5) return; ordem.set(k, ordem.size);
    if (/\s/.test(n) && n.length >= 6) { const c3 = n.slice(0, 3); (ux.get(c3) || ux.set(c3, []).get(c3)).push([k, n]); }
    else { const c3 = n.slice(0, 3), q = n.replace(/[.*+?^${}()|[\]\\]/g, "\\$&"); (um.get(c3) || um.set(c3, []).get(c3)).push([k, new RegExp(`^${q}\\s*([-–—:|,(/+&]|e\\s|$)`)]); } });
  for (const c of C) { c.ar = (c.a || []).filter(a => A[a]); const t = norm(c.n + " " + c.s), t1 = norm(c.n).trim(), ach = new Set();
    for (const [k, re] of um.get(t1.slice(0, 3)) || []) if (re.test(t1)) ach.add(k);
    for (let i = 0; i < t.length; i++) { if (i && al(t[i - 1])) continue; const cs = ux.get(t.slice(i, i + 3)); if (!cs) continue;
      for (const [k, n] of cs) if (t.startsWith(n, i) && !al(t[i + n.length] || " ")) ach.add(k); }
    for (const k of [...ach].sort((x, y) => ordem.get(x) - ordem.get(y))) if (!c.ar.includes(k)) c.ar.push(k);
    for (const a of c.ar) (porArt[a] ||= []).push(c); }
  if (dm) for (const c of dm.concertos) { const a = c.a[0]; if (!A[a] || (porArt[a] || []).some(x => x.d.includes(c.d[0]))) continue; S[c.l] = dm.salas[c.l]; c.ar = [a]; C.push(c); (porArt[a] ||= []).push(c); }
  // o mesmo concerto vindo de fontes ou páginas diferentes: mesmo dia, mesma sala e mesmos músicos (ou mesmo nome) → fica um só
  { const visto = new Map(), chave = c => { const s = S[c.l] || {}; return [c.d.join(","), norm(s.n || "").replace(/[^a-z0-9]/g, "").slice(0, 10) || norm(s.c || ""), c.ar.length ? [...c.ar].sort().join("+") : norm(c.n).replace(/[^a-z0-9]/g, "").slice(0, 18)].join("|"); };
    const melhor = (x, y) => (!!y.i - !!x.i) || (!!y.p - !!x.p) || (!!y.pg - !!x.pg);
    C = C.filter(c => { const k = chave(c), o = visto.get(k); if (!o) { visto.set(k, c); return true; } if (melhor(o, c) > 0) { const b = o.b || c.b, p = o.p, v = {...o}; Object.assign(o, c); if (b) o.b = b; if (!o.p) o.p = p; herda(o, v); } else { if (!o.b && c.b) o.b = c.b; if (!o.p && c.p) o.p = c.p; herda(o, c); } return false; });
    // segunda passagem: o mesmo dia e a mesma terra, com títulos que partilham as palavras que contam
    // («Macy Gray» e «Macy Gray - Braga»; «Gala Fado Solidário» e «Gala Solidária de Fado»).
    // Um título genérico («Concerto de Natal») só se junta a outro da mesma sala.
    const VAZIAS = new Set("concerto concertos natal de do da dos das the and e o a os as em no na com para pelo pela um uma ano novo fim gala noite tarde especial ao vivo live tour anos musica musicas espetaculo seg ter qua qui sex sab dom".split(" "));
    const pal = t => [...new Set(norm(t).replace(/^(temporada|ensaio geral)[^a-z]*\d\d\/\d\d.*?\d{1,2}:\d\d/, " ").replace(/\d{1,2}[-./ ]\w{3,}[-./ ]\d{2,4}/g, " ").split(/[^a-z0-9]+/).filter(w => w.length >= 3 && !VAZIAS.has(w) && !/^\d+$/.test(w)))];
    const igual = (a, b) => a === b || (a.length >= 4 && b.length >= 4 && (a.startsWith(b) || b.startsWith(a))) || (a.length >= 6 && b.length >= 6 && a.slice(0, 5) === b.slice(0, 5));
    const comuns = (x, y) => x.filter(a => y.some(b => igual(a, b))).length;
    // agrupa por distrito: as salas do Lagenda dizem a freguesia («Belém», «Campo Grande») e as outras fontes o concelho («Lisboa»)
    const terra = c => { const s = S[c.l] || {}; return norm(s.dist || s.c || s.n || ""); };
    const horas = h => [...new Set([...String(h || "").matchAll(/(\d{1,2})\s*(?:h|:)\s*(\d\d)?/g)].map(m => +m[1] * 60 + +(m[2] || 0)))];
    const grupos = new Map(); for (const c of C) { const k = c.d[0] + "|" + terra(c); (grupos.get(k) || grupos.set(k, []).get(k)).push(c); }
    const fora = new Set();
    for (const xs of grupos.values()) for (let i = 0; i < xs.length; i++) for (let j = i + 1; j < xs.length; j++) {
      const x = xs[i], y = xs[j]; if (fora.has(x) || fora.has(y)) continue;
      // várias datas: só se as de um estiverem todas no outro; horas: «20h», «20h00» e «sex: 20h; sáb: 21h» comparam-se pela hora
      const [cu, lo] = x.d.length <= y.d.length ? [x, y] : [y, x]; if (!cu.d.every(d => lo.d.includes(d))) continue;
      const hx = horas(x.h), hy = horas(y.h), mesmaTerra = norm((S[x.l] || {}).c) === norm((S[y.l] || {}).c) && !!norm((S[x.l] || {}).c);
      const partilham = x.ar.length && y.ar.length && x.ar.some(a => y.ar.includes(a));
      if (hx.length && hy.length && !hx.some(h => hy.includes(h)) && !(partilham && mesmaTerra)) continue;
      const px = pal(x.n), py = pal(y.n), sx = pal((S[x.l] || {}).n), sy = pal((S[y.l] || {}).n);
      const soTerra = c => norm((S[c.l] || {}).n) === norm((S[c.l] || {}).c);  // agendas que só dizem a terra, sem sala
      const mesmaSala = !soTerra(x) && !soTerra(y) && (x.l === y.l || sx.length && sy.length && comuns(sx, sy) / Math.min(sx.length, sy.length) >= 0.5);
      const terraX = norm((S[x.l] || {}).c || (S[x.l] || {}).n), terraY = norm((S[y.l] || {}).c || (S[y.l] || {}).n);
      const mesmos = terraX === terraY || mesmaSala
        ? partilham || (px.length && py.length ? comuns(px, py) / Math.min(px.length, py.length) >= 0.6 : mesmaSala)
        // terras diferentes no mesmo distrito (freguesia/concelho, ou fontes que erram a terra): os títulos têm de dizer o mesmo
        : comuns(px, py) >= 2 && comuns(px, py) / Math.min(px.length, py.length) >= 0.6;
      if (!mesmos) continue;
      const [fica, sai] = x.d.length !== y.d.length ? [lo, cu] : !px.length !== !py.length ? (px.length ? [x, y] : [y, x]) : melhor(x, y) > 0 ? [y, x] : [x, y];  // fica o que tem mais datas, ou o título com conteúdo
      fica.ar = [...new Set([...fica.ar, ...sai.ar])]; for (const k of ["i", "p", "h", "pg", "b"]) if (!fica[k] && sai[k]) fica[k] = sai[k]; herda(fica, sai); fora.add(sai);
    }
    C = C.filter(c => !fora.has(c));
    porArt = {}; for (const c of C) for (const a of c.ar || []) (porArt[a] ||= []).push(c); }
  ED = de || {};
  if (de) {
    const centro = {}; for (const x of Object.values(S)) if (x.lat && x.c) { const k = norm(x.c), q = centro[k] ||= [0, 0, 0, x.dist]; q[0] += x.lat; q[1] += x.lon; q[2]++; }
    for (const [a, e] of Object.entries(de)) {
      if (!A[a]) continue; if (e.bio) A[a].bio = e.bio; if (e.foto?.f) A[a].fp = e.foto; for (const [k, v] of Object.entries(e.lig || {})) A[a][k] = v;
      for (const c of e.concertos || []) {
        const ce = centro[norm(c.cidade)], l = "e" + norm(c.sala + c.cidade).replace(/[^a-z0-9]/g, "").slice(0, 40);
        S[l] ||= {n: c.sala, c: c.cidade, lat: ce ? ce[0] / ce[2] : null, lon: ce ? ce[1] / ce[2] : null, dist: ce ? ce[3] : "", web: ""};
        if ((porArt[a] || []).some(x => x.d.includes(c.d))) continue;
        const nc = {n: A[a].n, s: "", c: [], l, d: [c.d], h: c.h, p: c.p, g: c.g, a: [a], ar: [a], u: c.u, f: "o próprio músico"}; C.push(nc); (porArt[a] ||= []).push(nc);
      }
      // correções do próprio músico: «não é nosso» tira-o da página; «cancelado» fica marcado como cancelado
      if (e.terra) A[a].terra = e.terra; if (e.sem_foto) delete A[a].img;
      if (e.esconder?.length) {
        const k = (d, sala) => d + "|" + String(sala || "").trim().toLowerCase(), fora = new Map(e.esconder.map(x => [k(x.d, x.sala), x.m])), canc = new Set();
        porArt[a] = (porArt[a] || []).filter(c => { const m = c.d.map(d => fora.get(k(d, (S[c.l] || {}).n))).find(Boolean); if (!m) return true;
          if (m === "cancelado") { c.x = "cancelado"; c.xq = A[a].n; return true; }
          c.ar = (c.ar || []).filter(x => x !== a); if (!c.ar.length && c.f === "o próprio músico") canc.add(c); return false; });
        if (canc.size) { C = C.filter(c => !canc.has(c)); for (const c of canc) for (const x of c.ar) porArt[x] = (porArt[x] || []).filter(y => y !== c); }
      }
    }
  }
  for (const c of C) { (porSala[c.l] ||= []).push(c); c.id = c.pg || (c.l + "-" + hash(c.n + c.d[0]).toString(36)).replace(/[^a-z0-9-]/gi, ""); }
  concelhos(dco || []);
  const curto = location.pathname.replace(/^\/+|\/+$/g, ""), terra = /^terra\/([a-z0-9-]+)(?:\/\d{4}-\d{2})?$/.exec(curto), conc = /^concerto\/([a-zA-Z0-9-]+)$/.exec(curto), salaU = /^sala\/([a-z0-9-]+)$/.exec(curto), fesU = /^festival\/([a-z0-9-]+)$/.exec(curto), gen = /^genero\/[a-z0-9-]+$/.test(curto);
  if (curto && !location.hash) history.replaceState(null, "", "/" + (curto === "semana" ? "#semana" : curto === "festivais" ? "#festivais" : fesU ? "#f-" + fesU[1] : curto === "perto" ? "#perto" : curto === "este" ? "#este" : curto === "ir" ? "#ir" : /^combinar\/[a-z0-9]{10}$/.test(curto) ? "#ir-amigos-" + curto.slice(9) : curto === "lancamentos" ? "#lancamentos" : salaU ? (SALAS[salaU[1]] ? "#s-" + salaU[1] : "") : terra ? "#t-" + terra[1] : conc ? (C.some(c => c.id === conc[1]) ? "#e-" + conc[1] : "") : A[curto] ? "#a-" + curto : A[AL[curto]] ? "#a-" + AL[curto] : ""));
  // página de género: fica a lista escrita no servidor por cima da rede, até se mudar de página
  if ((gen || conc) && !location.hash && $("pre")) addEventListener("hashchange", () => $("pre")?.remove(), {once: true}); else $("pre")?.remove();
  const dists = [...new Set(Object.values(S).map(s => s.dist).filter(Boolean))].sort((a, b) => a.localeCompare(b, "pt"));
  for (const id of ["dist", "fdist"]) $(id).insertAdjacentHTML("beforeend", dists.map(d => `<option>${esc(d)}</option>`).join(""));
  if (location.hash.startsWith("#a-")) await carregaLig();
  lerEndereco();
  $("estilo").insertAdjacentHTML("beforeend", Object.entries(CATS).filter(([k]) => k !== "musica").map(([k, n]) => `<option value="${esc(k)}">${esc(n)}</option>`).join(""));
  // índice de pesquisa: músicos, salas e terras
  const nA = k => (porArt[k] || []).length;
  idxBusca = [...Object.entries(A).map(([k, v]) => ({k: norm(v.n), n: v.n, t: nA(k) ? `músico · ${nA(k)} concertos` : v.fim ? "histórico" : "músico", h: `#a-${k}`, peso: nA(k) * 10 + (v.fim ? 0 : 1)})),
    ...Object.entries(S).filter(([l]) => porSala[l]).map(([l, s]) => ({k: norm(s.n + " " + (s.c || "")), n: s.n, t: `sala · ${s.c || ""}`, h: `#s-${l}`, peso: porSala[l].length}))];
  const g = pd(dc.gerado); $("gerado").textContent = `Dados atualizados a ${g.getDate()} de ${MM[g.getMonth()]} de ${g.getFullYear()}.`;
  ligar(); atualizarTopo(); rota(); mostrarInstalar(); pertoSozinho();
  document.documentElement.classList.remove("a-abrir");
  setTimeout(carregaLig, 2500);
  if (!le("viu-local", false) && !st.local && ["#concertos", "#agenda"].includes(location.hash)) { guarda("viu-local", true); setTimeout(abrirLocal, 600); }
}).catch(() => { document.documentElement.classList.remove("a-abrir"); $("v-inicio").innerHTML = $("l-agenda").innerHTML = `<div class="vazio">Não foi possível carregar os concertos. Tenta recarregar a página.</div>`; });
}

/* aplicação instalável: guarda o essencial para abrir mesmo sem rede */
if ("serviceWorker" in navigator && location.protocol === "https:") addEventListener("load", () => navigator.serviceWorker.register("/sw.js").catch(() => {}));
