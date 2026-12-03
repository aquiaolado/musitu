{
const $ = id => document.getElementById(id);
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const M = ["jan","fev","mar","abr","mai","jun","jul","ago","set","out","nov","dez"], W = ["dom","seg","ter","qua","qui","sex","sáb"];
const iso = d => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,"0")}-${String(d.getDate()).padStart(2,"0")}`;
const pd = s => { const [a,b,c] = s.split("-").map(Number); return new Date(a, b-1, c); };
const norm = s => s.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();
const hv = (a, b) => { const r = Math.PI/180, x = Math.sin((b[0]-a[0])*r/2)**2 + Math.cos(a[0]*r)*Math.cos(b[0]*r)*Math.sin((b[1]-a[1])*r/2)**2; return 12742*Math.asin(Math.sqrt(x)); };
const LAB = {web:"Site oficial", ig:"Instagram", fb:"Facebook", yt:"YouTube", sp:"Spotify", bc:"Bandcamp"};
const URL0 = {web:x=>x, ig:x=>`https://www.instagram.com/${x}/`, fb:x=>`https://www.facebook.com/${x}`, yt:x=>`https://www.youtube.com/channel/${x}`, sp:x=>`https://open.spotify.com/artist/${x}`, bc:x=>`https://${x}.bandcamp.com/`};
const URL_ = new Proxy(URL0, {get: (o, k) => x => /^https?:/.test(x) ? x : o[k](x)});

let C = [], S = {}, A = {}, porArt = {}, eu = null, mapa = null, camada = null, limite = 60;
const st = {quando: "7", onde: "", km: 50, estilo: "", gratis: false, q: ""};
let seg = []; try { seg = JSON.parse(localStorage.getItem("musitu-seguidos") || "[]"); } catch (e) {}
const guardar = () => { try { localStorage.setItem("musitu-seguidos", JSON.stringify(seg)); } catch (e) {} };

function janela() {
  const h = new Date(), hoje = new Date(h.getFullYear(), h.getMonth(), h.getDate()), dia = n => iso(new Date(hoje.getFullYear(), hoje.getMonth(), hoje.getDate()+n));
  switch (st.quando) {
    case "hoje": return [dia(0), dia(0)];
    case "amanha": return [dia(1), dia(1)];
    case "fds": { const w = hoje.getDay(); if (w === 0) return [dia(0), dia(0)]; const s = 6 - w; return [dia(s), dia(s+1)]; }
    case "7": return [dia(0), dia(6)];
    default: return [dia(0), "9999"];
  }
}
function filtrar(semLugar) {
  const [de, ate] = janela(), q = norm(st.q.trim());
  const out = [];
  for (const c of C) {
    const datas = c.d.filter(x => x >= de && x <= ate); if (!datas.length) continue;
    const s = S[c.l];
    if (st.gratis && !c.g) continue;
    if (st.estilo && !c.c.includes(st.estilo)) continue;
    let dist = null;
    if (!semLugar && st.onde === "perto" && eu) { if (!s.lat) continue; dist = hv(eu, [s.lat, s.lon]); if (dist > st.km) continue; }
    else if (!semLugar && st.onde && st.onde !== "perto" && s.dist !== st.onde) continue;
    if (q && !norm(`${c.n} ${c.s} ${s.n} ${s.c} ${(c.ar||[]).map(a => A[a]?.n).join(" ")}`).includes(q)) continue;
    out.push({c, s, d: datas[0], mais: datas.length - 1, dist});
  }
  return out.sort((a, b) => a.d.localeCompare(b.d) || (a.c.h||"").localeCompare(b.c.h||""));
}
function bilhete({c, s, d, mais, dist}) {
  const x = pd(d), arts = (c.ar || []).filter(a => A[a]);
  const link = c.u || s.web || (c.pg ? `https://lagenda.pt/e/${c.pg}.html` : "");
  return `<article class="t"><div class="d"><span>${W[x.getDay()]}</span><b>${x.getDate()}</b><span>${M[x.getMonth()]}</span></div>
  <div class="b"><h3>${esc(c.n)}</h3>${c.s ? `<div class="meta">${esc(c.s)}</div>` : ""}
  <div class="meta">${esc(s.n)} · ${esc(s.c)}${c.h ? " · " + esc(c.h) : ""}${mais ? ` · mais ${mais} ${mais === 1 ? "data" : "datas"}` : ""}</div>
  ${arts.length ? `<div class="ar">${arts.map(a => `<a href="#a-${esc(a)}" class="${seg.includes(a) ? "seg" : ""}">${seg.includes(a) ? "♥ " : ""}${esc(A[a].n)}</a>`).join("")}</div>` : ""}</div>
  <div class="lado"><span class="tag ${c.g ? "livre" : ""}">${c.g ? "Entrada livre" : esc(c.p || "Preço por confirmar")}</span>${dist != null ? `<span class="km">${Math.round(dist)} km</span>` : ""}${link ? `<a class="km" href="${esc(link)}" target="_blank" rel="noopener">Mais informação</a>` : ""}${c.f ? `<span class="km">via ${esc(c.f)}</span>` : ""}</div></article>`;
}
function agenda() {
  const r = filtrar();
  $("c-agenda").textContent = r.length ? `${r.length} ${r.length === 1 ? "concerto" : "concertos"}` + (st.onde === "perto" && eu ? ` a menos de ${st.km} km` : "") : "";
  $("l-agenda").innerHTML = r.length ? r.slice(0, limite).map(bilhete).join("") : `<div class="vazio">Nenhum concerto com estes filtros. Experimenta «Tudo» ou outra zona.</div>`;
  $("mais").hidden = r.length <= limite;
}
function verMapa() {
  if (!window.L) { $("c-mapa").textContent = "O mapa não carregou. Verifica a ligação à internet."; return; }
  if (!mapa) {
    mapa = L.map("mapa", {scrollWheelZoom: false}).setView([39.6, -8.1], 7);
    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {maxZoom: 18, attribution: "© OpenStreetMap"}).addTo(mapa);
  }
  mapa.invalidateSize();
  if (camada) camada.remove();
  camada = L.layerGroup().addTo(mapa);
  const r = filtrar(), grupos = {};
  for (const x of r) (grupos[x.c.l] ||= []).push(x);
  const ls = Object.keys(grupos);
  $("c-mapa").textContent = `${r.length} ${r.length === 1 ? "concerto" : "concertos"} em ${ls.length} ${ls.length === 1 ? "sala" : "salas"}. Toca num círculo para ver o que há.`;
  const pts = [];
  for (const l of ls) {
    const s = S[l], g = grupos[l], n = g.length; if (!s.lat || !s.lon) continue; const tam = Math.min(44, 24 + n * 2);
    const ic = L.divIcon({className: "", html: `<div class="pin" style="width:${tam}px;height:${tam}px">${n}</div>`, iconSize: [tam, tam], iconAnchor: [tam/2, tam/2]});
    const html = `<div class="pop"><b>${esc(s.n)}</b>${esc(s.c)}<ul>${g.slice(0, 20).map(x => { const d = pd(x.d); return `<li>${W[d.getDay()]} ${d.getDate()} ${M[d.getMonth()]}${x.c.h ? " · " + esc(x.c.h) : ""} — ${esc(x.c.n)}${x.c.g ? " (entrada livre)" : ""}</li>`; }).join("")}</ul>${n > 20 ? `e mais ${n - 20}…` : ""}${s.web ? `<br><a href="${esc(s.web)}" target="_blank" rel="noopener">Página da sala</a>` : ""}</div>`;
    L.marker([s.lat, s.lon], {icon: ic}).bindPopup(html, {maxWidth: 300}).addTo(camada);
    pts.push([s.lat, s.lon]);
  }
  const enquadrar = () => { mapa.invalidateSize();
    if (st.onde === "perto" && eu) mapa.setView(eu, st.km <= 25 ? 10 : st.km <= 50 ? 9 : 8);
    else if (st.onde && pts.length) mapa.fitBounds(pts, {padding: [30, 30], maxZoom: 12});
    else mapa.setView([39.7, -8.0], innerWidth < 600 ? 6 : 7); };
  enquadrar(); setTimeout(enquadrar, 250);
}
function proximas(a) {
  const hoje = iso(new Date());
  return (porArt[a] || []).map(c => ({c, s: S[c.l], d: c.d.find(x => x >= hoje), mais: 0, dist: null})).filter(x => x.d).sort((x, y) => x.d.localeCompare(y.d));
}
function artistas() {
  const q = norm(st.q.trim());
  const l = Object.entries(A).filter(([k, v]) => !q || norm(v.n).includes(q))
    .map(([k, v]) => [k, v, proximas(k).length]).sort((x, y) => (y[2] > 0) - (x[2] > 0) || (!!x[1].fim) - (!!y[1].fim) || x[1].n.localeCompare(y[1].n, "pt"));
  $("c-art").textContent = `${l.length} músicos e bandas${q ? " encontrados" : ""}. Primeiro os que têm concertos marcados, no fim os históricos.`;
  $("l-art").innerHTML = l.slice(0, 400).map(([k, v, n]) => `<a class="cart" href="#a-${esc(k)}"><b>${seg.includes(k) ? "♥ " : ""}${esc(v.n)}</b><span>${n ? `${n} ${n === 1 ? "concerto" : "concertos"}` : v.fim ? "Histórico" : "Sem datas marcadas"}</span></a>`).join("") || `<div class="vazio">Nenhum músico com esse nome.</div>`;
}
function ficha(a) {
  const v = A[a]; if (!v) { location.hash = "artistas"; return; }
  const p = proximas(a), on = seg.includes(a);
  const links = Object.keys(LAB).filter(k => v[k]).map(k => `<a href="${esc(URL_[k](v[k]))}" target="_blank" rel="noopener">${LAB[k]}</a>`).join("");
  $("v-artista").innerHTML = `<div class="ficha"><a href="#artistas">← Todos os músicos</a><h1>${esc(v.n)}</h1>${v.fim ? `<p class="meta">Já não está em atividade. Fica aqui pela história e pela música que deixou.</p>` : ""}
  ${v.bio ? `<p class="bio">${esc(v.bio)}</p>` : ""}
  <button class="btn ${on ? "on" : "pri"}" id="bseg">${on ? "♥ A seguir" : "Seguir"}</button>
  <button class="btn" id="bedit">És deste projeto? Edita esta página</button>
  <div class="links">${links || `<span class="meta">Ainda não temos as páginas deste músico.</span>`}</div>
  <h2>${p.length ? `Próximos concertos (${p.length})` : "Sem concertos marcados"}</h2>
  <div class="lista">${p.map(bilhete).join("") || `<div class="vazio">Quando houver datas novas aparecem aqui${on ? "" : ". Segue para não perderes"}.</div>`}</div></div>`;
  $("bseg").onclick = () => { seg = on ? seg.filter(x => x !== a) : [...seg, a]; guardar(); ficha(a); };
  $("bedit").onclick = () => editar(a);
}
function editar(a) {
  const v = A[a], d = document.createElement("dialog"); d.className = "ed";
  const linha = i => `<fieldset class="cl"><legend>Concerto ${i + 1}</legend><input type="date" name="d${i}" aria-label="Data"><input name="h${i}" placeholder="Hora (21h30)"><input name="sala${i}" placeholder="Sala ou local"><input name="cidade${i}" placeholder="Terra"><input name="p${i}" placeholder="Preço"><label class="chk"><input type="checkbox" name="g${i}"> Entrada livre</label><input name="u${i}" placeholder="Ligação para bilhetes ou mais informação"></fieldset>`;
  d.innerHTML = `<form method="dialog" id="fed"><h2>Editar a página de ${esc(v.n)}</h2>
  <p class="meta">As alterações são vistas pela equipa do Musitu antes de aparecerem no site. O email não é publicado; serve só para te contactarmos se for preciso.</p>
  <label>O teu nome<input name="quem" required></label><label>O teu email<input name="email" type="email" required></label>
  <label>Descrição (curta)<textarea name="bio" rows="3" maxlength="1200">${esc(v.bio || "")}</textarea></label>
  ${Object.entries(LAB).map(([k, n]) => `<label>${n}<input name="l_${k}" type="url" placeholder="https://" value="${v[k] ? esc(URL_[k](v[k])) : ""}"></label>`).join("")}
  <h3>Acrescentar concertos</h3>${[0, 1, 2].map(linha).join("")}
  <label>Mais alguma coisa?<textarea name="nota" rows="2" maxlength="600"></textarea></label>
  <input name="website" class="armadilha" tabindex="-1" autocomplete="off">
  <p id="ed-msg" class="meta"></p><div class="acoes"><button class="btn pri" value="enviar">Enviar</button> <button class="btn" value="cancelar" formnovalidate>Cancelar</button></div></form>`;
  document.body.append(d); d.showModal();
  d.querySelector("#fed").addEventListener("submit", ev => {
    if (ev.submitter?.value !== "enviar") { d.close(); d.remove(); return; }
    ev.preventDefault();
    const f = new FormData(ev.target), lig = {}, concertos = [];
    for (const k of Object.keys(LAB)) { const x = (f.get("l_" + k) || "").trim(); if (x && x !== (v[k] ? URL_[k](v[k]) : "")) lig[k] = x; }
    for (const i of [0, 1, 2]) if (f.get("d" + i) && f.get("sala" + i)) concertos.push({d: f.get("d" + i), h: f.get("h" + i), sala: f.get("sala" + i), cidade: f.get("cidade" + i), p: f.get("p" + i), g: f.get("g" + i) ? 1 : 0, u: f.get("u" + i)});
    const corpo = {artista: a, nome: v.n, quem: f.get("quem"), email: f.get("email"), bio: (f.get("bio") || "") === (v.bio || "") ? "" : f.get("bio"), lig, concertos, nota: f.get("nota"), website: f.get("website")};
    $("ed-msg").textContent = "A enviar…";
    fetch("editar.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify(corpo)}).then(r => r.json())
      .then(r => { if (r.ok) { ev.target.innerHTML = `<h2>Obrigado!</h2><p>Recebemos as alterações para ${esc(v.n)}. Aparecem no site depois de vistas pela equipa.</p><button class="btn pri" value="cancelar">Fechar</button>`; } else $("ed-msg").textContent = r.erro || "Não foi possível enviar."; })
      .catch(() => { $("ed-msg").textContent = "Não foi possível enviar. Tenta outra vez."; });
  });
  d.addEventListener("close", () => d.remove());
}
function seguidos() {
  if (!seg.length) { $("c-seg").textContent = ""; $("l-seg").innerHTML = `<div class="vazio">Ainda não segues nenhum músico. Abre a ficha de um músico e carrega em «Seguir».</div>`; return; }
  const r = seg.filter(a => A[a]).flatMap(proximas).sort((x, y) => x.d.localeCompare(y.d));
  $("c-seg").innerHTML = `Segues ${seg.length}: ${seg.filter(a => A[a]).map(a => `<a href="#a-${esc(a)}">${esc(A[a].n)}</a>`).join(", ")}.`;
  $("l-seg").innerHTML = r.map(bilhete).join("") || `<div class="vazio">Nenhum dos músicos que segues tem concertos marcados por agora.</div>`;
}
function rota() {
  const h = location.hash.slice(1) || "agenda", v = h.startsWith("a-") ? "artista" : (["agenda","mapa","artistas","seguidos"].includes(h) ? h : "agenda");
  for (const s of document.querySelectorAll(".vista")) s.hidden = s.id !== "v-" + v;
  for (const a of $("nav").children) a.classList.toggle("on", a.getAttribute("href") === "#" + v);
  $("filtros").hidden = v === "artista";
  for (const id of ["quando","onde","km","estilo"]) $(id).parentElement === $("filtros") && ($(id).style.display = (v === "artistas" || v === "seguidos") ? "none" : "");
  $("gratis").parentElement.style.display = (v === "artistas" || v === "seguidos") ? "none" : "";
  if (v === "agenda") agenda(); else if (v === "mapa") verMapa(); else if (v === "artistas") artistas(); else if (v === "seguidos") seguidos(); else ficha(h.slice(2));
  if (v === "artista") window.scrollTo(0, 0);
}
function ligar() {
  $("quando").addEventListener("click", e => { const b = e.target.closest("button"); if (!b) return; st.quando = b.dataset.v; for (const x of $("quando").children) x.setAttribute("aria-pressed", x === b); limite = 60; rota(); });
  $("q").addEventListener("input", () => { st.q = $("q").value; limite = 60; rota(); });
  $("estilo").addEventListener("change", () => { st.estilo = $("estilo").value; rota(); });
  $("gratis").addEventListener("change", () => { st.gratis = $("gratis").checked; rota(); });
  $("km").addEventListener("change", () => { st.km = +$("km").value; rota(); });
  $("onde").addEventListener("change", () => {
    st.onde = $("onde").value; $("km").hidden = st.onde !== "perto";
    if (st.onde === "perto" && !eu) {
      if (!navigator.geolocation) { alertar("Este navegador não indica a localização. Escolhe uma zona na lista."); return; }
      $("c-agenda").textContent = "A obter a tua localização…";
      navigator.geolocation.getCurrentPosition(p => { eu = [p.coords.latitude, p.coords.longitude]; rota(); },
        () => { alertar("Não foi possível saber onde estás. Escolhe uma zona na lista."); $("onde").value = ""; st.onde = ""; $("km").hidden = true; rota(); }, {timeout: 10000});
    } else rota();
  });
  $("mais").addEventListener("click", () => { limite += 60; agenda(); });
  addEventListener("hashchange", rota);
}
function alertar(t) { $("c-agenda").textContent = t; $("c-mapa").textContent = t; }

Promise.all([fetch("data/concertos.json").then(r => r.json()), fetch("data/artistas.json").then(r => r.json()), fetch("data/concertos_musicos.json").then(r => r.ok ? r.json() : null).catch(() => null), fetch("edicoes.php", {cache: "no-store"}).then(r => r.ok ? r.json() : null).catch(() => null)]).then(([dc, da, dm, de]) => {
  C = dc.concertos; S = dc.salas; A = da.artistas;
  // liga concertos a músicos: pela lista do Lagenda e pelo nome do músico no título
  const nomes = Object.entries(A).filter(([k, v]) => v.n.length >= 6 || v.n.includes(" ")).map(([k, v]) => [k, new RegExp(`(^|[^a-z0-9])${norm(v.n).replace(/[.*+?^${}()|[\]\\]/g, "\\$&")}([^a-z0-9]|$)`)]);
  for (const c of C) {
    c.ar = (c.a || []).filter(a => A[a]);
    const t = norm(c.n + " " + c.s);
    for (const [k, re] of nomes) if (!c.ar.includes(k) && re.test(t)) c.ar.push(k);
    for (const a of c.ar) (porArt[a] ||= []).push(c);
  }
  // concertos lidos nos sites dos próprios músicos (sem repetir os que já vêm do Lagenda)
  if (dm) for (const c of dm.concertos) {
    const a = c.a[0]; if (!A[a] || (porArt[a] || []).some(x => x.d.includes(c.d[0]))) continue;
    S[c.l] = dm.salas[c.l]; c.ar = [a]; C.push(c); (porArt[a] ||= []).push(c);
  }
  // edições aprovadas feitas pelos próprios músicos
  if (de) {
    const centro = {};
    for (const x of Object.values(S)) if (x.lat && x.c) { const k = norm(x.c), a = centro[k] ||= [0, 0, 0, x.dist]; a[0] += x.lat; a[1] += x.lon; a[2]++; }
    for (const [a, e] of Object.entries(de)) {
      if (!A[a]) continue;
      if (e.bio) A[a].bio = e.bio;
      for (const [k, v] of Object.entries(e.lig || {})) A[a][k] = v;
      for (const c of e.concertos || []) {
        const ce = centro[norm(c.cidade || "")], l = "e" + norm(c.sala + "|" + c.cidade).replace(/[^a-z0-9]/g, "").slice(0, 40);
        S[l] ||= {n: c.sala, c: c.cidade, lat: ce ? ce[0] / ce[2] : null, lon: ce ? ce[1] / ce[2] : null, dist: ce ? ce[3] : "", web: ""};
        if ((porArt[a] || []).some(x => x.d.includes(c.d))) continue;
        const nc = {n: A[a].n, s: "", c: [], l, d: [c.d], h: c.h, p: c.p, g: c.g, a: [a], ar: [a], u: c.u, f: "o próprio músico"};
        C.push(nc); (porArt[a] ||= []).push(nc);
      }
    }
  }
  const dists = [...new Set(Object.values(S).map(s => s.dist).filter(Boolean))].sort((a, b) => a.localeCompare(b, "pt"));
  $("onde").insertAdjacentHTML("beforeend", dists.map(d => `<option value="${esc(d)}">${esc(d)}</option>`).join(""));
  $("estilo").insertAdjacentHTML("beforeend", Object.entries(dc.cats).filter(([k]) => k !== "musica").map(([k, n]) => `<option value="${esc(k)}">${esc(n)}</option>`).join(""));
  const g = pd(dc.gerado); $("gerado").textContent = `Dados de ${g.getDate()} de ${["janeiro","fevereiro","março","abril","maio","junho","julho","agosto","setembro","outubro","novembro","dezembro"][g.getMonth()]} de ${g.getFullYear()}.`;
  ligar(); rota();
}).catch(() => { $("l-agenda").innerHTML = `<div class="vazio">Não foi possível carregar os concertos. Tenta recarregar a página.</div>`; });
}
