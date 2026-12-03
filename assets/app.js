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
const LAB = {web:"Site oficial", ig:"Instagram", fb:"Facebook", yt:"YouTube", sp:"Spotify", bc:"Bandcamp"};
const URL0 = {web:x=>x, ig:x=>`https://www.instagram.com/${x}/`, fb:x=>`https://www.facebook.com/${x}`, yt:x=>`https://www.youtube.com/channel/${x}`, sp:x=>`https://open.spotify.com/artist/${x}`, bc:x=>`https://${x}.bandcamp.com/`};
const URL_ = new Proxy(URL0, {get: (o, k) => x => /^https?:/.test(x) ? x : o[k](x)});
const CORES = ["#1d3fbb","#c2410c","#0f766e","#7c3aed","#b91c1c","#0369a1","#a16207","#be185d","#15803d","#4338ca"];
const av = (n, g) => { const h = [...n].reduce((a, c) => a * 31 + c.charCodeAt(0) >>> 0, 7); const ini = n.replace(/[^\p{L}\p{N} ]/gu, "").split(/\s+/).filter(Boolean).slice(0, 2).map(p => p[0]).join("").toUpperCase() || "♪"; return `<span class="av${g ? " g" : ""}" style="background:${CORES[h % CORES.length]}" aria-hidden="true">${esc(ini)}</span>`; };
const guarda = (k, v) => { try { localStorage.setItem("musitu-" + k, JSON.stringify(v)); } catch (e) {} };
const le = (k, v) => { try { return JSON.parse(localStorage.getItem("musitu-" + k)) ?? v; } catch (e) { return v; } };
function aviso(t) { const d = document.createElement("div"); d.className = "aviso"; d.textContent = t; document.body.append(d); setTimeout(() => d.remove(), 2600); }

/* ---------- estado ---------- */
let C = [], S = {}, A = {}, porArt = {}, porSala = {}, CATS = {}, mapas = {}, dias = 10, limArt = 120;
const st = Object.assign({quando: "7", gratis: false, estilo: "", local: null}, le("filtros", {}));
let seg = le("seguidos", []);
const segue = a => seg.includes(a);
function alternar(a) { seg = segue(a) ? seg.filter(x => x !== a) : [...seg, a]; guarda("seguidos", seg); aviso(segue(a) ? `A seguir ${A[a].n}` : `Deixaste de seguir ${A[a].n}`); rota(); }
const guardaFiltros = () => guarda("filtros", {quando: st.quando, gratis: st.gratis, estilo: st.estilo, local: st.local});

/* ---------- filtros ---------- */
function janela() {
  switch (st.quando) {
    case "hoje": return [somar(0), somar(0)];
    case "amanha": return [somar(1), somar(1)];
    case "fds": { const w = hoje0().getDay(); if (w === 0) return [somar(0), somar(0)]; return [somar(6 - w), somar(7 - w)]; }
    case "7": return [somar(0), somar(6)];
    case "30": return [somar(0), somar(30)];
    default: return [somar(0), "9999"];
  }
}
function filtrar() {
  const [de, ate] = janela(), L = st.local, out = [];
  for (const c of C) {
    const s = S[c.l]; if (!s) continue;
    if (st.gratis && !c.g) continue;
    if (st.estilo && !c.c.includes(st.estilo)) continue;
    let dist = null;
    if (L && L.lat != null) { if (!s.lat) continue; dist = hv([L.lat, L.lon], [s.lat, s.lon]); if (dist > L.km) continue; }
    else if (L && L.dist && s.dist !== L.dist) continue;
    for (const d of c.d) if (d >= de && d <= ate) out.push({c, s, d, dist});
  }
  return out.sort((a, b) => a.d.localeCompare(b.d) || (a.c.h || "99").localeCompare(b.c.h || "99"));
}

/* ---------- bilhete ---------- */
function rotuloDia(d) { const x = pd(d), dif = Math.round((x - hoje0()) / 864e5); return dif === 0 ? "Hoje" : dif === 1 ? "Amanhã" : WW[x.getDay()]; }
function bilhete({c, s, d, dist}, semData) {
  const link = c.u || s.web || (c.pg ? `https://lagenda.pt/e/${c.pg}.html` : "");
  const arts = (c.ar || []).filter(a => A[a]).slice(0, 6);
  const x = pd(d), mh = /^(\d{1,2}h(\d{2})?)/.exec(c.h || ""), hr = mh ? mh[1] : "", nota = c.h && c.h !== hr ? c.h : "";
  return `<article class="t" data-l="${esc(c.l)}">
  <div class="hora">${semData ? `${x.getDate()} ${M[x.getMonth()]}<small>${W[x.getDay()]}${hr ? " · " + esc(hr) : ""}</small>` : (hr ? esc(hr) : "—")}</div>
  <div><h3>${esc(c.n)}</h3>${c.s && c.s !== c.n ? `<div class="meta">${esc(c.s)}</div>` : ""}${nota ? `<div class="meta">${esc(nota)}</div>` : ""}
  <a class="sala" href="#s-${esc(c.l)}"><svg><use href="#i-pin"/></svg>${esc(s.n)}${s.c && s.c !== s.n ? ", " + esc(s.c) : ""}${dist != null ? ` · ${dist < 1 ? "<1" : Math.round(dist)} km` : ""}</a>
  <div class="linha2">
    <span class="tag ${c.g ? "livre" : ""}">${c.g ? "Entrada livre" : esc(c.p || "Preço por confirmar")}</span>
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

/* ---------- agenda ---------- */
function meus() {
  const lista = seg.filter(a => A[a]);
  if (!lista.length) return `<div class="convite"><h2>Segue os teus músicos</h2><p>Procura quem gostas de ouvir e carrega em «Seguir». Os concertos deles aparecem aqui primeiro.</p><a class="btn" href="#artistas">Encontrar músicos</a></div>`;
  const cards = lista.map(a => [a, proximas(a)[0]]).sort((x, y) => (x[1]?.d || "9").localeCompare(y[1]?.d || "9"));
  return `<section class="meus"><h2><svg><use href="#i-cor"/></svg>Os teus músicos</h2><div class="fila">${cards.map(([a, p]) => `<a href="#a-${esc(a)}"><b>${esc(A[a].n)}</b><span>${p ? `${rotuloDia(p.d)}, ${pd(p.d).getDate()} ${M[pd(p.d).getMonth()]} · ${esc(p.s.c || p.s.n)}` : "Sem datas marcadas"}</span></a>`).join("")}</div></section>`;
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
function desenhaMapa(id, r) {
  if (!window.L) { $(id).innerHTML = `<div class="vazio">O mapa não carregou. Verifica a ligação à internet.</div>`; return; }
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
function artistas() {
  const so = $("so-datas").checked;
  const l = Object.entries(A).map(([k, v]) => [k, v, proximas(k).length]).filter(x => !so || x[2])
    .sort((x, y) => (y[2] > 0) - (x[2] > 0) || (!!x[1].fim) - (!!y[1].fim) || x[1].n.localeCompare(y[1].n, "pt"));
  $("c-art").textContent = `${l.length.toLocaleString("pt-PT")} músicos e bandas. Primeiro os que têm concertos marcados.`;
  $("l-art").innerHTML = l.slice(0, limArt).map(([k, v, n]) => `<a class="cart" href="#a-${esc(k)}">${av(v.n)}<div><b>${segue(k) ? "♥ " : ""}${esc(v.n)}</b><span>${n ? `${n} ${n === 1 ? "concerto" : "concertos"}` : v.fim ? "Histórico" : "Sem datas marcadas"}</span></div></a>`).join("");
  $("mais-art").hidden = l.length <= limArt;
}
function ficha(a) {
  const v = A[a]; if (!v) { location.hash = "artistas"; return; }
  const p = proximas(a), on = segue(a), prox = p[0];
  const links = Object.keys(LAB).filter(k => v[k]).map(k => `<a href="${esc(URL_[k](v[k]))}" target="_blank" rel="noopener">${LAB[k]}</a>`).join("");
  $("v-artista").innerHTML = `<div class="ficha"><a class="volta" href="#artistas">← Músicos</a>
  <div class="hero">${av(v.n, 1)}<div><h1>${esc(v.n)}</h1>${v.fim ? `<p class="meta">Já não está em atividade. Fica aqui pela história e pela música que deixou.</p>` : ""}</div></div>
  ${v.bio ? `<p class="bio">${esc(v.bio)}</p>` : ""}
  <div class="botoes"><button class="btn ${on ? "on" : "pri"}" data-seg="${esc(a)}"><svg><use href="#i-cor"/></svg>${on ? "A seguir" : "Seguir"}</button>
  <button class="btn" data-part="${esc(v.n)} no Musitu||| ${esc(location.href)}"><svg><use href="#i-part"/></svg>Partilhar</button>
  <button class="btn" id="bedit">És deste projeto? Edita esta página</button></div>
  ${links ? `<div class="links">${links}</div>` : ""}
  ${prox ? `<div class="prox"><small>Próximo concerto</small><b>${rotuloDia(prox.d)}, ${pd(prox.d).getDate()} de ${MM[pd(prox.d).getMonth()]}</b>${esc(prox.s.n)}${prox.s.c ? ", " + esc(prox.s.c) : ""}</div>` : ""}
  <h2>${p.length ? `Todos os concertos (${p.length})` : "Sem concertos marcados"}</h2>
  ${p.map(x => bilhete(x, true)).join("") || `<div class="vazio">Quando houver datas novas aparecem aqui.${on ? "" : " Segue para as veres primeiro na tua agenda."}</div>`}</div>`;
  $("bedit").onclick = () => editar(a);
}
function sala(l) {
  const s = S[l]; if (!s) { location.hash = "agenda"; return; }
  const h = somar(0), r = (porSala[l] || []).flatMap(c => c.d.filter(d => d >= h).map(d => ({c, s, d, dist: null}))).sort((x, y) => x.d.localeCompare(y.d));
  $("v-sala").innerHTML = `<div class="ficha"><a class="volta" href="#agenda">← Agenda</a><div class="hero"><div><h1>${esc(s.n)}</h1><p class="meta">${esc(s.mor || s.c || "")}${s.dist ? " · " + esc(s.dist) : ""}</p></div></div>
  <div class="botoes">${s.web ? `<a class="btn" href="${esc(s.web)}" target="_blank" rel="noopener">Página da sala</a>` : ""}${s.lat ? `<a class="btn" href="https://www.openstreetmap.org/?mlat=${s.lat}&mlon=${s.lon}#map=17/${s.lat}/${s.lon}" target="_blank" rel="noopener"><svg><use href="#i-pin"/></svg>Como chegar</a>` : ""}</div>
  ${s.lat ? `<div id="mapa3" class="mapa mini"></div>` : ""}
  <h2>${r.length ? `Próximos concertos (${r.length})` : "Sem concertos marcados"}</h2>${r.map(x => bilhete(x, true)).join("") || `<div class="vazio">Não temos concertos marcados para esta sala.</div>`}</div>`;
  if (s.lat && window.L) { if (mapas.mapa3) { mapas.mapa3.remove(); } const m = mapas.mapa3 = L.map("mapa3", {scrollWheelZoom: false, zoomControl: false}).setView([s.lat, s.lon], 15);
    L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {maxZoom: 19, attribution: "© OpenStreetMap"}).addTo(m);
    L.marker([s.lat, s.lon], {icon: L.divIcon({className: "", html: `<div class="pin" style="width:28px;height:28px">♪</div>`, iconSize: [28, 28]})}).addTo(m); }
}
function seguidos() {
  const lista = seg.filter(a => A[a]);
  if (!lista.length) { $("v-seguidos").innerHTML = `<div class="ficha"><h1>Os teus músicos</h1><div class="vazio">Ainda não segues ninguém. Procura um músico e carrega em «Seguir»: os concertos dele aparecem aqui e no topo da agenda.<br><a class="btn pri" href="#artistas">Encontrar músicos</a></div></div>`; return; }
  const r = lista.flatMap(proximas).sort((x, y) => x.d.localeCompare(y.d));
  $("v-seguidos").innerHTML = `<div class="ficha"><h1>Os teus músicos</h1><div class="grelha">${lista.map(a => `<a class="cart" href="#a-${esc(a)}">${av(A[a].n)}<div><b>${esc(A[a].n)}</b><span>${proximas(a).length || "Sem"} ${proximas(a).length === 1 ? "concerto" : "concertos"}</span></div></a>`).join("")}</div>
  <h2>Próximos concertos</h2>${r.map(x => bilhete(x, true)).join("") || `<div class="vazio">Nenhum dos músicos que segues tem concertos marcados por agora.</div>`}</div>`;
}

/* ---------- editar (músicos) ---------- */
function editar(a) {
  const v = A[a], d = document.createElement("dialog"); d.className = "ed";
  const linha = i => `<fieldset class="cl"><legend>Concerto ${i + 1}</legend><input type="date" name="d${i}" aria-label="Data"><input name="h${i}" placeholder="Hora (ex.: 21h30)"><input name="sala${i}" placeholder="Sala ou local"><input name="cidade${i}" placeholder="Terra"><input name="p${i}" placeholder="Preço"><label class="chk"><input type="checkbox" name="g${i}"> Entrada livre</label><input name="u${i}" placeholder="Ligação para bilhetes ou mais informação"></fieldset>`;
  d.innerHTML = `<form method="dialog" id="fed"><h2>Editar a página de ${esc(v.n)}</h2>
  <p class="meta">As alterações são vistas pela equipa do Musitu antes de aparecerem. O email não é publicado.</p>
  <label>O teu nome<input name="quem" required></label><label>O teu email<input name="email" type="email" required></label>
  <label>Descrição curta<textarea name="bio" rows="3" maxlength="1200">${esc(v.bio || "")}</textarea></label>
  ${Object.entries(LAB).map(([k, n]) => `<label>${n}<input name="l_${k}" type="url" placeholder="https://" value="${v[k] ? esc(URL_[k](v[k])) : ""}"></label>`).join("")}
  <h3>Acrescentar concertos</h3>${[0, 1, 2].map(linha).join("")}
  <label>Mais alguma coisa?<textarea name="nota" rows="2" maxlength="600"></textarea></label>
  <input name="website" class="armadilha" tabindex="-1" autocomplete="off">
  <p id="ed-msg" class="meta"></p><div class="acoes"><button class="btn pri" value="enviar">Enviar</button><button class="btn" value="cancelar" formnovalidate>Cancelar</button></div></form>`;
  document.body.append(d); d.showModal();
  d.querySelector("#fed").addEventListener("submit", ev => {
    if (ev.submitter?.value !== "enviar") { d.close(); return; }
    ev.preventDefault();
    const f = new FormData(ev.target), lig = {}, concertos = [];
    for (const k of Object.keys(LAB)) { const x = (f.get("l_" + k) || "").trim(); if (x && x !== (v[k] ? URL_[k](v[k]) : "")) lig[k] = x; }
    for (const i of [0, 1, 2]) if (f.get("d" + i) && f.get("sala" + i)) concertos.push({d: f.get("d" + i), h: f.get("h" + i), sala: f.get("sala" + i), cidade: f.get("cidade" + i), p: f.get("p" + i), g: f.get("g" + i) ? 1 : 0, u: f.get("u" + i)});
    const corpo = {artista: a, nome: v.n, quem: f.get("quem"), email: f.get("email"), bio: (f.get("bio") || "") === (v.bio || "") ? "" : f.get("bio"), lig, concertos, nota: f.get("nota"), website: f.get("website")};
    $("ed-msg").textContent = "A enviar…";
    fetch("editar.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify(corpo)}).then(r => r.json())
      .then(r => { if (r.ok) ev.target.innerHTML = `<h2>Obrigado!</h2><p>Recebemos as alterações para ${esc(v.n)}. Aparecem no site depois de vistas pela equipa.</p><div class="acoes"><button class="btn pri" value="cancelar">Fechar</button></div>`; else $("ed-msg").textContent = r.erro || "Não foi possível enviar."; })
      .catch(() => { $("ed-msg").textContent = "Não foi possível enviar. Tenta outra vez."; });
  });
  d.addEventListener("close", () => d.remove());
}

/* ---------- calendário e partilha ---------- */
function calendario(l, d, n) {
  const c = C.find(x => x.l === l && x.d.includes(d) && x.n === n) || {}, s = S[l] || {};
  const m = /(\d{1,2})h(\d{2})?/.exec(c.h || ""), dt = d.replace(/-/g, "");
  const ini = m ? `${dt}T${m[1].padStart(2, "0")}${(m[2] || "00")}00` : dt;
  const fim = m ? `${dt}T${String(Math.min(23, +m[1] + 2)).padStart(2, "0")}${(m[2] || "00")}00` : iso(new Date(pd(d).getTime() + 864e5)).replace(/-/g, "");
  const e = t => String(t || "").replace(/[\\,;]/g, x => "\\" + x).replace(/\n/g, " ");
  const ics = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Musitu//PT", "BEGIN:VEVENT", `UID:${dt}-${l}@musitu`, `DTSTAMP:${new Date().toISOString().replace(/[-:]/g, "").slice(0, 15)}Z`,
    m ? `DTSTART;TZID=Europe/Lisbon:${ini}` : `DTSTART;VALUE=DATE:${ini}`, m ? `DTEND;TZID=Europe/Lisbon:${fim}` : `DTEND;VALUE=DATE:${fim}`,
    `SUMMARY:${e(n)}`, `LOCATION:${e([s.n, s.c].filter(Boolean).join(", "))}`, `DESCRIPTION:${e("Visto no Musitu · " + (c.u || s.web || ""))}`, "END:VEVENT", "END:VCALENDAR"].join("\r\n");
  const a = document.createElement("a"); a.href = URL.createObjectURL(new Blob([ics], {type: "text/calendar"})); a.download = "concerto.ics"; a.click();
  aviso("Abre o ficheiro para o juntar ao teu calendário");
}
function partilhar(n, d, s, link) {
  const txt = d ? `${n} · ${pd(d).getDate()} de ${MM[pd(d).getMonth()]}${s ? " · " + s : ""}` : n;
  const url = link && link.trim() ? link.trim() : location.href;
  if (navigator.share) navigator.share({title: n, text: txt, url}).catch(() => {});
  else navigator.clipboard?.writeText(`${txt} ${url}`).then(() => aviso("Copiado. Já podes colar onde quiseres."), () => aviso(url));
}

/* ---------- localização ---------- */
function textoLocal() { const L = st.local; if (!L) return "Todo o país"; return L.lat != null ? `${L.nome || "Perto de ti"} · ${L.km} km` : L.dist; }
function abrirLocal() { $("dl-msg").textContent = ""; $("dist").value = st.local?.dist || ""; $("km").value = st.local?.km || 50; $("dlocal").showModal(); }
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
    if (dsel) st.local = {dist: dsel, km: +$("km").value};
    else if (st.local && st.local.lat != null) st.local.km = +$("km").value;
    else st.local = null;
    guardaFiltros(); atualizarTopo(); rota();
  });
}
function atualizarTopo() {
  $("local-txt").textContent = textoLocal();
  for (const b of $("quando").children) b.setAttribute("aria-pressed", b.dataset.v === st.quando);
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

/* ---------- rotas ---------- */
function rota() {
  const h = location.hash.slice(1) || "agenda";
  const v = h.startsWith("a-") ? "artista" : h.startsWith("s-") ? "sala" : (["agenda", "mapa", "artistas", "seguidos"].includes(h) ? h : "agenda");
  for (const s of document.querySelectorAll(".vista")) s.hidden = s.id !== "v-" + v;
  for (const a of $("nav").children) a.classList.toggle("on", a.getAttribute("href") === "#" + (v === "artista" ? "artistas" : v === "sala" ? "agenda" : v));
  $("filtros").hidden = !["agenda", "mapa"].includes(v);
  if (v === "agenda") agenda(); else if (v === "mapa") vistaMapa(); else if (v === "artistas") artistas(); else if (v === "seguidos") seguidos(); else if (v === "artista") ficha(h.slice(2)); else sala(h.slice(2));
}
function ligar() {
  $("quando").addEventListener("click", e => { const b = e.target.closest("button"); if (!b) return; st.quando = b.dataset.v; dias = 10; guardaFiltros(); atualizarTopo(); rota(); });
  $("bgratis").onclick = () => { st.gratis = !st.gratis; guardaFiltros(); atualizarTopo(); rota(); };
  $("estilo").onchange = () => { st.estilo = $("estilo").value; guardaFiltros(); rota(); };
  $("mais").onclick = () => { dias += 10; agenda(); };
  $("mais-art").onclick = () => { limArt += 240; artistas(); };
  $("so-datas").onchange = () => { limArt = 120; artistas(); };
  $("q").addEventListener("input", sugerir);
  $("q").addEventListener("keydown", e => { if (e.key === "Enter") { const a = $("sug").querySelector("a"); if (a) { location.hash = a.getAttribute("href"); $("sug").hidden = true; $("q").value = ""; $("q").blur(); } } if (e.key === "Escape") $("sug").hidden = true; });
  $("sug").addEventListener("click", () => { $("sug").hidden = true; $("q").value = ""; });
  document.addEventListener("click", e => {
    if (!e.target.closest(".busca")) $("sug").hidden = true;
    const s = e.target.closest("[data-seg]"); if (s) return alternar(s.dataset.seg);
    const c = e.target.closest("[data-cal]"); if (c) return calendario(...c.dataset.cal.split("|"));
    const p = e.target.closest("[data-part]"); if (p) return partilhar(...p.dataset.part.split("|"));
    const ac = e.target.closest("[data-acao]"); if (ac) { if (ac.dataset.acao === "alargar") { st.quando = "tudo"; st.gratis = false; st.estilo = ""; guardaFiltros(); atualizarTopo(); rota(); } else abrirLocal(); }
  });
  addEventListener("hashchange", () => { rota(); scrollTo(0, 0); });
  ligarLocal();
}

/* ---------- altura do topo, para os títulos dos dias encostarem aos filtros ---------- */
const medir = () => { const t = document.querySelector(".topo").offsetHeight, f = $("filtros").hidden ? 0 : $("filtros").offsetHeight;
  document.documentElement.style.setProperty("--topo", t + "px"); document.documentElement.style.setProperty("--cab", (t + f) + "px"); };
new ResizeObserver(medir).observe(document.body); addEventListener("hashchange", () => setTimeout(medir, 0));

/* ---------- arranque ---------- */
const json = u => fetch(u, {cache: u.endsWith(".php") ? "no-store" : "default"}).then(r => r.ok ? r.json() : null).catch(() => null);
Promise.all([json("data/concertos.json"), json("data/artistas.json"), json("data/concertos_musicos.json"), json("edicoes.php")]).then(([dc, da, dm, de]) => {
  if (!dc || !da) throw 0;
  C = dc.concertos; S = dc.salas; A = da.artistas; CATS = dc.cats;
  const nomes = Object.entries(A).filter(([k, v]) => !v.fim && (v.n.length >= 6 || v.n.includes(" "))).map(([k, v]) => [k, new RegExp(`(^|[^a-z0-9])${norm(v.n).replace(/[.*+?^${}()|[\]\\]/g, "\\$&")}([^a-z0-9]|$)`)]);
  for (const c of C) { c.ar = (c.a || []).filter(a => A[a]); const t = norm(c.n + " " + c.s); for (const [k, re] of nomes) if (!c.ar.includes(k) && re.test(t)) c.ar.push(k); for (const a of c.ar) (porArt[a] ||= []).push(c); }
  if (dm) for (const c of dm.concertos) { const a = c.a[0]; if (!A[a] || (porArt[a] || []).some(x => x.d.includes(c.d[0]))) continue; S[c.l] = dm.salas[c.l]; c.ar = [a]; C.push(c); (porArt[a] ||= []).push(c); }
  if (de) {
    const centro = {}; for (const x of Object.values(S)) if (x.lat && x.c) { const k = norm(x.c), q = centro[k] ||= [0, 0, 0, x.dist]; q[0] += x.lat; q[1] += x.lon; q[2]++; }
    for (const [a, e] of Object.entries(de)) {
      if (!A[a]) continue; if (e.bio) A[a].bio = e.bio; for (const [k, v] of Object.entries(e.lig || {})) A[a][k] = v;
      for (const c of e.concertos || []) {
        const ce = centro[norm(c.cidade)], l = "e" + norm(c.sala + c.cidade).replace(/[^a-z0-9]/g, "").slice(0, 40);
        S[l] ||= {n: c.sala, c: c.cidade, lat: ce ? ce[0] / ce[2] : null, lon: ce ? ce[1] / ce[2] : null, dist: ce ? ce[3] : "", web: ""};
        if ((porArt[a] || []).some(x => x.d.includes(c.d))) continue;
        const nc = {n: A[a].n, s: "", c: [], l, d: [c.d], h: c.h, p: c.p, g: c.g, a: [a], ar: [a], u: c.u, f: "o próprio músico"}; C.push(nc); (porArt[a] ||= []).push(nc);
      }
    }
  }
  for (const c of C) (porSala[c.l] ||= []).push(c);
  const dists = [...new Set(Object.values(S).map(s => s.dist).filter(Boolean))].sort((a, b) => a.localeCompare(b, "pt"));
  $("dist").insertAdjacentHTML("beforeend", dists.map(d => `<option>${esc(d)}</option>`).join(""));
  $("estilo").insertAdjacentHTML("beforeend", Object.entries(CATS).filter(([k]) => k !== "musica").map(([k, n]) => `<option value="${esc(k)}">${esc(n)}</option>`).join(""));
  // índice de pesquisa: músicos, salas e terras
  const nA = k => (porArt[k] || []).length;
  idxBusca = [...Object.entries(A).map(([k, v]) => ({k: norm(v.n), n: v.n, t: nA(k) ? `músico · ${nA(k)} concertos` : v.fim ? "histórico" : "músico", h: `#a-${k}`, peso: nA(k) * 10 + (v.fim ? 0 : 1)})),
    ...Object.entries(S).filter(([l]) => porSala[l]).map(([l, s]) => ({k: norm(s.n + " " + (s.c || "")), n: s.n, t: `sala · ${s.c || ""}`, h: `#s-${l}`, peso: porSala[l].length}))];
  const g = pd(dc.gerado); $("gerado").textContent = `Dados atualizados a ${g.getDate()} de ${MM[g.getMonth()]} de ${g.getFullYear()}.`;
  ligar(); atualizarTopo(); rota();
  if (!le("viu-local", false) && !st.local && (location.hash || "#agenda") === "#agenda") { guarda("viu-local", true); setTimeout(abrirLocal, 600); }
}).catch(() => { $("l-agenda").innerHTML = `<div class="vazio">Não foi possível carregar os concertos. Tenta recarregar a página.</div>`; });
}
