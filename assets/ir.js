/* «Ir a concertos» (#ir, musitu.pt/ir): ferramentas para escolher, combinar e não perder concertos.
   - #ir-fds        O que faço este fim de semana? Três perguntas (onde, que dia, que ambiente) e três concertos.
   - #ir-amigos     Combinar com amigos: um grupo com uma ligação; cada um junta os seus músicos (ou faz o «Este ou este?»)
                    e aparecem os concertos de que todos gostam (ir.php guarda só alcunhas opcionais e músicos).
   - #ir-faltam     Faltam-me estes: músicos que segues, com concertos perto, que ainda não viste ao vivo (diário de tu.js).
   - #ir-escapadinha Um fim de semana e uma distância: terras com dois ou mais concertos e o caminho até lá.
   - #ir-presente   Três perguntas sobre os gostos de alguém e sai um concerto para oferecer.
   - Na página do concerto: «Antes do concerto» (as músicas que costumam tocar, do setlist.fm, e lembrete no dia por
     notificação) e «Vais sozinho?» (contagem anónima e de onde vêm, só por distrito e só a partir de duas pessoas).
   Lê o estado de app.js por window.MU; app.js chama Ir.vista(v, h) no fim de cada rota(), depois de tu.js. */
{
const U = window.MU;
const $ = id => document.getElementById(id);
const e = s => U.esc(s);
const hoje = () => U.somar(0);
const plural = (n, um, v) => `${n} ${n === 1 ? um : v}`;
const post = (u, corpo) => fetch(u, {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify(corpo)}).then(r => r.json()).catch(() => ({erro: "Sem ligação. Tenta outra vez."}));
const json = u => fetch(u, {cache: "no-store"}).then(r => r.json()).catch(() => ({}));
const dataLonga = d => { const x = U.pd(d); return `${U.WW[x.getDay()]}, ${x.getDate()} de ${U.MM[x.getMonth()]}`; };
const dataCurta = d => { const x = U.pd(d); return `${x.getDate()} ${U.M[x.getMonth()]}`; };
const carrega = `<div class="carrega" role="status" aria-label="A carregar"><i></i><i></i><i></i></div>`;
let G = {a: {}, f: {}, m: {}};
const prepara = () => U.generosJ().then(g => { G = {a: {}, f: {}, m: {}, ...(g || {})}; });

/* ---------- gostos de um concerto: géneros dos músicos, a categoria da fonte e palavras do título ---------- */
const DA_CAT = {classica: ["classica"], opera: ["classica"], coros: ["coros", "filarmonica"], jazz: ["jazz", "blues", "soul"], rock: ["rock", "pop", "indie"], hiphop: ["hiphop"], "fado-mundo": ["fado", "folk", "africana"], noite: ["eletronica"], experimental: ["experimental"]};
const PALAVRAS = [[/\bfado/, "fado"], [/\bjazz/, "jazz"], [/\bblues/, "blues"], [/\b(dj|djs|techno|house|eletr[oó]nic|electr[oó]nic|rave)\b/, "eletronica"], [/\b(coro|coral|cant[ao]res)\b/, "coros"],
  [/\b(orquestra|sinf[oó]nic|piano|quarteto|recital|camerata|[oó]pera|barroc|violino|violoncelo)/, "classica"], [/filarm[oó]nica|banda de m[uú]sica/, "filarmonica"], [/\brock\b/, "rock"], [/\bmetal\b/, "metal"], [/\bpunk|hardcore\b/, "punk"],
  [/\b(hip.?hop|rap|trap)\b/, "hiphop"], [/\breggae|dub\b/, "reggae"], [/\b(kizomba|afro|semba|kuduro|funan|morna)/, "africana"], [/\b(folk|tradicional|cante|adufe|gaita|concertina|cavaquinho)/, "folk"], [/\b(soul|funk|gospel|r&b)\b/, "soul"], [/\bpimba|bail[eo] popular|arraial\b/, "popular"]];
const GC = new WeakMap();
function gostosC(c) {
  if (GC.has(c)) return GC.get(c);
  const g = new Set();
  for (const a of c.ar || []) { if (G.a[a]) g.add(G.a[a]); for (const x of G.m?.[a] || []) g.add(x); }
  for (const k of c.c || []) for (const x of DA_CAT[k] || []) g.add(x);
  const t = U.norm(c.n + " " + (c.s || ""));
  for (const [re, x] of PALAVRAS) if (re.test(t)) g.add(x);
  GC.set(c, g); return g;
}
const portugueses = c => (c.ar || []).filter(a => U.A[a]);
// preço mais baixo em euros (null = não se sabe; 0 = entrada livre)
function euros(c) { if (c.g) return 0; const n = [...String(c.p || "").matchAll(/(\d+(?:[.,]\d{1,2})?)\s*(€|eur)/gi)].map(m => parseFloat(m[1].replace(",", "."))).filter(x => x > 0 && x < 9999); return n.length ? Math.min(...n) : null; }

/* ---------- onde estou: a escolha da agenda, a localização ou um distrito ---------- */
const distritos = () => [...new Set(Object.values(U.S).map(s => s.dist).filter(Boolean))].sort((a, b) => a.localeCompare(b, "pt"));
function centro(dist) { const l = Object.values(U.S).filter(s => s.dist === dist && s.lat); return l.length ? {lat: l.reduce((t, s) => t + s.lat, 0) / l.length, lon: l.reduce((t, s) => t + s.lon, 0) / l.length} : null; }
function origem() {
  const L = U.st.local, m = U.le("ir-onde", null);
  if (L?.lat != null) return {lat: L.lat, lon: L.lon, nome: "perto de ti", dist: U.distLocal()};
  if (m?.lat != null) return m;
  const d = L?.dist || m?.dist; if (d) return {...centro(d), dist: d, nome: "no distrito de " + d};
  return null;
}
function localizar() {
  return new Promise((ok, falha) => {
    if (!navigator.geolocation) return falha("Este navegador não indica a localização. Escolhe um distrito.");
    navigator.geolocation.getCurrentPosition(p => { const o = {lat: p.coords.latitude, lon: p.coords.longitude, nome: "perto de ti"}; o.dist = maisPerto(o); U.guarda("ir-onde", o); ok(o); },
      () => falha("Não foi possível saber onde estás. Escolhe um distrito."), {timeout: 10000, maximumAge: 6e5});
  });
}
function maisPerto(o) { let m = "", md = 1e9; for (const s of Object.values(U.S)) if (s.lat && s.dist) { const d = U.hv([o.lat, o.lon], [s.lat, s.lon]); if (d < md) { md = d; m = s.dist; } } return m; }
const escolheOnde = (id, txt) => `<div class="ir-onde"><button class="btn" data-ir="geo"><svg><use href="#i-pin"/></svg>Usar a minha localização</button>
  <label class="ir-sel">${txt || "ou um distrito"} <select id="${id}"><option value="">Escolher</option>${distritos().map(d => `<option>${e(d)}</option>`).join("")}</select></label></div>`;

/* concertos (não cancelados) entre duas datas, com a distância a partir de o */
function entre(de, ate, o) {
  const r = [];
  for (const c of U.C) {
    if (c.x) continue; const s = U.S[c.l]; if (!s) continue;
    const dist = o?.lat != null && s.lat ? U.hv([o.lat, o.lon], [s.lat, s.lon]) : null;
    for (const d of c.d) if (d >= de && d <= ate) r.push({c, s, d, dist});
  }
  return r;
}
const umPorConcerto = r => { const v = new Set(); return r.filter(x => !v.has(x.c) && v.add(x.c)); };
const bilhetes = l => l.map(x => U.bilhete(x, true)).join("");

/* fins de semana: sexta a domingo (o que está a decorrer conta, sem os dias que já passaram) */
function fimDeSemana(n = 0) {
  const h = U.pd(hoje()), w = h.getDay(), sexta = new Date(h.getFullYear(), h.getMonth(), h.getDate() + (w === 0 ? -2 : 5 - w) + 7 * n);
  return [0, 1, 2].map(i => U.iso(new Date(sexta.getFullYear(), sexta.getMonth(), sexta.getDate() + i))).filter(d => d >= hoje());
}
const nomeFds = dias => { const a = U.pd(dias[0]), b = U.pd(dias[dias.length - 1]); return a.getMonth() === b.getMonth() ? `${a.getDate()}${dias.length > 1 ? "–" + b.getDate() : ""} ${U.M[a.getMonth()]}` : `${dataCurta(dias[0])} – ${dataCurta(dias[dias.length - 1])}`; };

/* ---------- a página de entrada (#ir) ---------- */
const FERR = [["ir-fds", "O que faço este fim de semana?", "Três perguntas, três concertos."],
  ["ir-escapadinha", "Escapadinha", "Uma terra com vários concertos, a uma distância à tua escolha."],
  ["ir-faltam", "Faltam-me estes", "Os teus músicos que vão tocar perto e que ainda não viste ao vivo."],
  ["ir-amigos", "Combinar com amigos", "Uma ligação para o grupo e os concertos de que todos gostam."],
  ["ir-presente", "Oferecer um concerto", "Três perguntas sobre quem o vai receber e sai um bilhete."]];
function entrada() {
  $("v-ir").innerHTML = `<div class="ficha ir"><h1>Ir a concertos</h1><p class="meta">Para escolher, combinar e não perder concertos.</p>
    <nav class="ir-ferr">${FERR.map(([h, t, s]) => `<a href="#${h}"><b>${e(t)}</b><span>${e(s)}</span></a>`).join("")}</nav>
    <p class="meta ir-nota">Na página de cada concerto há ainda «Antes do concerto», com as músicas que costumam tocar e um lembrete no dia, e «Vais sozinho?», para saber quem mais vai sem ninguém se expor.</p></div>`;
}
/* entrada discreta na página inicial e na lista de concertos */
function convite(n = 0) {
  const v = $("v-generos"); if (!v || v.querySelector("#ir-ini")) return;
  const ini = v.querySelector(".ini"); if (!ini) { if (n < 40) setTimeout(() => convite(n + 1), 150); return; }
  ini.insertAdjacentHTML("afterend", `<nav class="ir-ini" id="ir-ini" aria-label="Ir a concertos"><a href="#ir-fds">O que faço este fim de semana?</a><a href="#ir-escapadinha">Escapadinha</a><a href="#ir-amigos">Combinar com amigos</a><a href="#ir-presente">Oferecer um concerto</a></nav>`);
}

/* ---------- O que faço este fim de semana? ---------- */
const AMB = [["calmo", "Tranquilo, sentado", ["classica", "coros", "fado", "jazz", "autor", "blues", "filarmonica"]],
  ["dancar", "Para dançar", ["eletronica", "hiphop", "africana", "reggae", "soul", "popular", "pop"]],
  ["guitarras", "Guitarras e energia", ["rock", "metal", "punk", "indie"]],
  ["raizes", "Fado e tradição", ["fado", "folk", "popular", "africana"]],
  ["surpresa", "Surpreende-me", []]];
let F = null;
function fds() {
  F ||= {passo: 0, o: null, dias: null, amb: "", gratis: false, pag: 0};
  const el = $("v-ir"), o = origem(), dias = fimDeSemana(), prox = fimDeSemana(1);
  const cab = (t, n) => `<a class="volta" href="#ir">← Ir a concertos</a><div class="ir-cab"><h1>${t}</h1><p class="meta">${n} de 3</p></div><div class="este-barra" aria-hidden="true"><i style="width:${(n - 1) / 3 * 100}%"></i></div>`;
  if (F.passo === 0) {
    el.innerHTML = `<div class="ficha ir">${cab("Onde estás?", 1)}<div class="ir-ops">${o ? `<button class="ir-op" data-ir="fds-aqui"><b>${e(o.nome[0].toUpperCase() + o.nome.slice(1))}</b><span>Onde escolheste da última vez</span></button>` : ""}</div>${escolheOnde("ir-fds-dist")}<p class="meta" id="ir-msg"></p></div>`;
    $("ir-fds-dist").onchange = ev => { if (ev.target.value) { F.o = {...centro(ev.target.value), dist: ev.target.value, nome: "no distrito de " + ev.target.value}; F.passo = 1; fds(); } };
  } else if (F.passo === 1) {
    const ops = dias.length > 1 ? [...dias.map(d => [d, d === hoje() ? "Hoje, " + U.WW[U.pd(d).getDay()] : U.WW[U.pd(d).getDay()][0].toUpperCase() + U.WW[U.pd(d).getDay()].slice(1), dataCurta(d)]), [dias.join(","), "Qualquer um", nomeFds(dias)]]
      : [...dias.map(d => [d, "Hoje, " + U.WW[U.pd(d).getDay()], dataCurta(d)]), [prox.join(","), "O próximo fim de semana", nomeFds(prox)]];
    el.innerHTML = `<div class="ficha ir">${cab("Que dia?", 2)}<div class="ir-ops">${ops.map(([v, t, s]) => `<button class="ir-op" data-ir-dia="${v}"><b>${e(t)}</b><span>${e(s)}</span></button>`).join("")}</div><button class="ic ir-atras" data-ir="fds-atras">Voltar atrás</button></div>`;
  } else if (F.passo === 2) {
    el.innerHTML = `<div class="ficha ir">${cab("Que ambiente?", 3)}<div class="ir-ops">${AMB.map(([k, t]) => `<button class="ir-op" data-ir-amb="${k}"><b>${e(t)}</b></button>`).join("")}</div>
      <label class="chk ir-chk"><input type="checkbox" id="ir-gratis"${F.gratis ? " checked" : ""}> Só com entrada livre</label><button class="ic ir-atras" data-ir="fds-atras">Voltar atrás</button></div>`;
    $("ir-gratis").onchange = ev => { F.gratis = ev.target.checked; };
  } else fdsFim();
}
function fdsFim() {
  const amb = AMB.find(x => x[0] === F.amb), gs = new Set(amb[2]), o = F.o;
  let r = umPorConcerto(entre(F.dias[0], F.dias[F.dias.length - 1], o?.nome === "perto de ti" ? o : null).filter(x => !F.gratis || x.c.g));
  // perto: até 40 km (se não chegar, até 80 e depois 150), ou o distrito escolhido
  if (o?.lat != null && o.nome === "perto de ti") { for (const km of [40, 80, 150]) { const p = r.filter(x => x.dist != null && x.dist <= km); if (p.length >= 6 || km === 150) { r = p; break; } } }
  else if (o?.dist) r = r.filter(x => x.s.dist === o.dist);
  const pontos = x => { const g = gostosC(x.c), pt = portugueses(x.c);
    return (gs.size ? ([...g].some(y => gs.has(y)) ? 4 : g.size ? -3 : -1) : 0) + (pt.some(U.segue) ? 5 : 0) + (pt.length ? 1.5 : 0) + (x.c.i || pt.some(a => U.A[a].img || U.A[a].fp) ? 0.6 : 0) - (x.dist != null ? x.dist / 30 : 0) + (x.c.b === "esgotado" ? -6 : 0) + Math.random() * 0.6; };
  const l = r.map(x => [x, pontos(x)]).sort((a, b) => b[1] - a[1]);
  // três de salas diferentes, a cada «outros três»
  const vistos = new Set(), grupos = []; let g = [];
  for (const [x] of l) { if (vistos.has(x.c.l) && l.length > 12) continue; vistos.add(x.c.l); g.push(x); if (g.length === 3) { grupos.push(g); g = []; } }
  if (g.length) grupos.push(g);
  const tres = grupos[F.pag % Math.max(1, grupos.length)] || [];
  const quando = F.dias.length > 1 ? "este fim de semana" : F.dias[0] === hoje() ? "hoje" : U.WW[U.pd(F.dias[0]).getDay()];
  $("v-ir").innerHTML = `<div class="ficha ir"><a class="volta" href="#ir">← Ir a concertos</a><div class="ir-cab"><h1>${tres.length ? `Para ${e(quando)}` : "Não encontrámos"}</h1><p class="meta">${e(amb[1])}${o ? " · " + e(o.nome) : ""}${F.gratis ? " · entrada livre" : ""}</p></div>
    ${tres.length ? `<div class="ir-res">${tres.map(x => U.bilhete(x, true)).join("")}</div>` : `<div class="vazio">Não há concertos com estas respostas. Experimenta outro ambiente ou outro dia.</div>`}
    <div class="botoes">${grupos.length > 1 ? `<button class="btn pri" data-ir="fds-mais">Outros três</button>` : ""}<button class="btn" data-ir="fds-outra">Mudar as respostas</button><a class="btn" href="#agenda" data-q="fds">Ver tudo na agenda</a></div></div>`;
}

/* ---------- Combinar com amigos ---------- */
let GR = null;  // {g, d}
const meusGrupos = () => U.le("ir-grupos", []);
const ligGrupo = g => `${location.origin}/combinar/${g}`;
function amigos(g) {
  const el = $("v-ir");
  if (!g) {
    const l = meusGrupos();
    el.innerHTML = `<div class="ficha ir"><a class="volta" href="#ir">← Ir a concertos</a><h1>Combinar com amigos</h1>
      <p class="ir-txt">Crias um grupo e mandas a ligação. Cada pessoa junta os músicos de que gosta, ou faz o «Este ou este?», e aqui aparecem os concertos de que todos gostam.</p>
      <p class="meta">Só se guarda o nome que cada um quiser escrever, os músicos escolhidos e o distrito. O grupo apaga-se sozinho três meses depois da última mexida.</p>
      <div class="botoes"><button class="btn pri" data-ir="grupo-novo">Criar um grupo</button></div>
      ${l.length ? `<h2>Os teus grupos</h2><ul class="ir-grupos">${l.map(x => `<li><a href="#ir-amigos-${e(x.g)}">Grupo de ${e(dataCurta(x.d))}</a></li>`).join("")}</ul>` : ""}</div>`;
    return;
  }
  el.innerHTML = `<div class="ficha ir">${carrega}</div>`;
  json(`ir.php?g=${encodeURIComponent(g)}&id=${U.meuId()}`).then(d => {
    if (location.hash !== "#ir-amigos-" + g) return;
    if (!d.p) { U.guarda("ir-grupos", meusGrupos().filter(x => x.g !== g)); el.innerHTML = `<div class="ficha ir"><a class="volta" href="#ir-amigos">← Combinar com amigos</a><div class="vazio">${e(d.erro || "Não foi possível abrir o grupo.")}</div></div>`; return; }
    GR = {g, d};
    if (!meusGrupos().some(x => x.g === g)) U.guarda("ir-grupos", [{g, d: d.criado}, ...meusGrupos()].slice(0, 10));
    const eu = d.p.find(x => x.eu), outros = d.p.filter(x => !x.eu);
    const nomes = d.p.map(x => x.eu ? "tu" : x.n || "alguém");
    const seg = U.seg.filter(a => U.A[a]);
    const juntar = `<div class="ir-juntar"><label class="ir-sel">O teu nome <small>(opcional, para os outros saberem quem és)</small><input id="ir-nome" maxlength="24" value="${e(eu?.n || U.le("ir-nome", ""))}" autocomplete="nickname"></label>
      <p class="meta">De que géneros gostas? <small>(até 4)</small></p><div class="ir-gens" id="ir-gens">${Object.entries(G.f).map(([k, n]) => `<button type="button" aria-pressed="${(eu?.gs || []).includes(k)}" data-g="${k}">${e(n)}</button>`).join("")}</div>
      <div class="botoes">${seg.length ? `<button class="btn pri" data-ir="grupo-juntar">${eu ? "Atualizar a minha parte" : `Juntar-me com os ${plural(seg.length, "músico que sigo", "músicos que sigo")}`}</button>` : `<button class="btn pri" data-ir="grupo-juntar">${eu ? "Atualizar a minha parte" : "Juntar-me com estes géneros"}</button>`}
      <button class="btn" data-ir="grupo-este">${seg.length ? "Escolher mais no «Este ou este?»" : "Escolher músicos no «Este ou este?»"}</button></div></div>`;
    el.innerHTML = `<div class="ficha ir"><a class="volta" href="#ir-amigos">← Combinar com amigos</a><h1>Combinar com amigos</h1>
      <p class="meta">${d.p.length ? `No grupo: ${e(nomes.join(", "))}` : "Ainda ninguém se juntou"}.</p>
      <div class="botoes"><button class="btn${eu ? " pri" : ""}" data-ir="grupo-partilhar"><svg><use href="#i-part"/></svg>Mandar a ligação</button><a class="btn" href="https://wa.me/?text=${encodeURIComponent("Vamos a um concerto? Diz de que músicos gostas e o Musitu mostra os que agradam a todos: " + ligGrupo(g))}" target="_blank" rel="noopener">WhatsApp</a></div>
      ${eu ? `<div id="ir-comuns"></div><details class="ir-det"><summary>Mudar a minha parte</summary>${juntar}<p><button class="ic" data-ir="grupo-sair">Sair do grupo</button></p></details>` : `<h2>Junta-te</h2>${juntar}`}</div>`;
    if (eu) comuns(d.p, outros.length);
  });
}
function gostosPessoa(x) { const g = new Set(x.gs); for (const a of x.a) if (G.a[a]) g.add(G.a[a]); return g; }
function comuns(p, nOutros) {
  const zs = [...new Set(p.map(x => x.z).filter(Boolean))];
  const r = umPorConcerto(entre(hoje(), U.somar(75), null)).filter(x => !zs.length || zs.includes(x.s.dist));
  const P = p.map(x => ({a: new Set(x.a), g: gostosPessoa(x)}));
  const l = r.map(x => { const g = gostosC(x.c), ns = P.map(q => (x.c.ar || []).some(a => q.a.has(a)) ? 3 : [...g].some(y => q.g.has(y)) ? 1 : 0); return [x, ns.filter(Boolean).length, ns.reduce((t, n) => t + n, 0)]; })
    .filter(y => y[2] > 0).sort((a, b) => b[1] - a[1] || b[2] - a[2] || a[0].d.localeCompare(b[0].d));
  const todos = l.filter(y => y[1] === P.length).map(y => y[0]).slice(0, 10), quase = P.length > 2 ? l.filter(y => y[1] === P.length - 1).map(y => y[0]).slice(0, 6) : [];
  $("ir-comuns").innerHTML = !nOutros ? `<div class="vazio">Manda a ligação aos teus amigos. Quando se juntarem, aparecem aqui os concertos de que todos gostam.</div>${todos.length ? `<h2>Para já, a teu gosto</h2>${bilhetes(todos.slice(0, 5))}` : ""}`
    : `${todos.length ? `<h2>Todos gostam</h2>${bilhetes(todos)}` : `<div class="vazio">Ainda não há concertos de que todos gostem${zs.length ? " em " + e(zs.join(", ")) : ""}. Experimentem juntar mais músicos ou géneros.</div>`}${quase.length ? `<h2>Quase todos</h2>${bilhetes(quase)}` : ""}
      ${zs.length ? `<p class="meta">Concertos nos próximos dois meses e meio, em ${e(zs.join(", "))}.</p>` : ""}`;
}
async function grupoNovo() {
  const r = await post("ir.php", {acao: "grupo-novo"}); if (!r.g) return U.aviso(r.erro || "Não foi possível criar o grupo.");
  U.guarda("ir-grupos", [{g: r.g, d: hoje()}, ...meusGrupos()].slice(0, 10));
  location.hash = "ir-amigos-" + r.g;
}
async function grupoJuntar(g, gs, nome) {
  const seg = U.seg.filter(a => U.A[a]);
  if (!seg.length && !gs.length) return U.aviso("Escolhe pelo menos um género ou segue alguns músicos");
  U.guarda("ir-nome", nome);
  const r = await post("ir.php", {acao: "grupo-juntar", g, id: U.meuId(), n: nome, a: seg.slice(-80), gs, z: origem()?.dist || U.distLocal()});
  if (!r.ok) return U.aviso(r.erro || "Não foi possível.");
  U.aviso("Estás no grupo"); amigos(g);
}

/* ---------- Faltam-me estes ---------- */
function faltam() {
  const el = $("v-ir"), seg = U.seg.filter(a => U.A[a]), o = origem(), km = U.le("ir-km-faltam", 100);
  const cab = `<a class="volta" href="#ir">← Ir a concertos</a><h1>Faltam-me estes</h1>`;
  if (!seg.length) { el.innerHTML = `<div class="ficha ir">${cab}<p class="ir-txt">Aqui aparecem os músicos que segues que vão tocar perto de ti e que ainda não viste ao vivo.</p><div class="botoes"><a class="btn pri" href="#este">Escolher os meus músicos</a><a class="btn" href="#artistas">Procurar músicos</a></div></div>`; return; }
  const diario = Object.values(U.le("diario", {}));
  const visto = a => diario.filter(x => (x.ar || []).includes(a)).map(x => x.d).sort().pop() || "";
  const l = [];
  for (const a of seg) {
    const v = visto(a);
    if (v && v >= U.somar(-365)) continue;  // viste há menos de um ano: não falta
    const p = U.proximas(a).filter(x => !x.c.x).map(x => ({...x, dist: o?.lat != null && x.s.lat ? U.hv([o.lat, o.lon], [x.s.lat, x.s.lon]) : null}))
      .filter(x => !o || km >= 9999 || (x.dist != null ? x.dist <= km : x.s.dist === o.dist));
    if (p.length) l.push([a, v, p[0], p.length]);
  }
  l.sort((x, y) => (!!x[1] - !!y[1]) || x[2].d.localeCompare(y[2].d));
  el.innerHTML = `<div class="ficha ir">${cab}<p class="meta">Músicos que segues com concertos ${o ? e(o.nome) : "no país"} e que nunca marcaste no teu diário (ou viste há mais de um ano).</p>
    <div class="chips ir-chips" role="group" aria-label="Distância">${o ? [[50, "50 km"], [100, "100 km"], [200, "200 km"], [9999, "Todo o país"]].map(([k, t]) => `<button data-ir-km="${k}" aria-pressed="${km === k}">${t}</button>`).join("") : ""}</div>
    ${o ? "" : escolheOnde("ir-faltam-dist", "Para ver só os que vêm perto, usa a localização ou")}
    ${l.length ? `<div class="ir-faltam">${l.map(([a, v, x, n]) => `<div class="ir-f"><a class="ft" href="#a-${e(a)}">${U.retrato(a)}</a><div><b><a href="#a-${e(a)}">${e(U.A[a].n)}</a></b>
      <span class="meta">${v ? `Viste ao vivo em ${U.pd(v).getFullYear()}` : "Nunca viste ao vivo"}</span>
      <a class="ir-prox" href="#e-${e(x.c.id)}">${e(dataLonga(x.d))} · ${e(x.s.n)}${x.s.c && x.s.c !== x.s.n ? ", " + e(x.s.c) : ""}${x.dist != null ? ` · ${Math.round(x.dist)} km` : ""}</a>${n > 1 ? `<span class="meta">e mais ${n - 1}</span>` : ""}</div></div>`).join("")}</div>`
      : `<div class="vazio">${o && km < 9999 ? "Nenhum dos teus músicos que faltam vem tocar até esta distância. Experimenta mais longe." : "Já viste todos os teus músicos com concertos marcados. Bom sinal!"}</div>`}
    <p class="meta ir-nota">Depois de um concerto, marca «Estive lá» na página dele e o músico sai desta lista.</p></div>`;
  const s = $("ir-faltam-dist"); if (s) s.onchange = ev => { if (ev.target.value) { U.guarda("ir-onde", {...centro(ev.target.value), dist: ev.target.value, nome: "no distrito de " + ev.target.value}); faltam(); } };
}
/* em «Os teus músicos»: uma linha para a lista dos que faltam */
function faltamConvite() {
  const v = $("v-seguidos"); if (!v || v.querySelector("#ir-faltam-l") || !U.seg.some(a => U.A[a])) return;
  const h1 = v.querySelector("h1"); if (!h1) return;
  (h1.closest(".cab") || h1).insertAdjacentHTML("afterend", `<nav class="ir-ini" id="ir-faltam-l" aria-label="Ir a concertos"><a href="#ir-faltam">Faltam-me estes</a><a href="#ir-amigos">Combinar com amigos</a><a href="#ir-fds">Este fim de semana</a></nav>`);
}

/* ---------- Escapadinha ---------- */
function escapadinha() {
  const el = $("v-ir"), o = origem(), n = U.le("ir-esc-fds", 0), km = U.le("ir-esc-km", 160);
  const fins = [0, 1, 2, 3, 4, 5].map(fimDeSemana).filter(x => x.length);
  const dias = fins[Math.min(n, fins.length - 1)];
  const cab = `<a class="volta" href="#ir">← Ir a concertos</a><h1>Escapadinha</h1>`;
  const escolhas = `<p class="meta">Que fim de semana?</p><div class="chips ir-chips" role="group" aria-label="Fim de semana">${fins.map((f, i) => `<button data-ir-esc="${i}" aria-pressed="${i === n}">${e(nomeFds(f))}</button>`).join("")}</div>
    <p class="meta">Até onde?</p><div class="chips ir-chips" role="group" aria-label="Distância">${[[80, "Cerca de 1 hora"], [160, "Até 2 horas"], [250, "Até 3 horas"], [400, "Mais longe"]].map(([k, t]) => `<button data-ir-ekm="${k}" aria-pressed="${km === k}">${t}</button>`).join("")}</div>`;
  if (!o?.lat) { el.innerHTML = `<div class="ficha ir">${cab}<p class="ir-txt">Escolhes um fim de semana e a distância, e propomos terras com vários concertos e o caminho até lá. Primeiro: de onde partes?</p>${escolheOnde("ir-esc-dist")}<p class="meta" id="ir-msg"></p></div>`;
    $("ir-esc-dist").onchange = ev => { if (ev.target.value) { U.guarda("ir-onde", {...centro(ev.target.value), dist: ev.target.value, nome: "no distrito de " + ev.target.value}); escapadinha(); } }; return; }
  const terras = {};
  for (const x of entre(dias[0], dias[dias.length - 1], o)) {
    if (x.dist == null || x.dist < 25 || x.dist > km) continue;
    const t = x.s.conc || x.s.c || x.s.dist; if (!t) continue;
    (terras[t] ||= {t, l: [], salas: new Set()}).l.push(x); terras[t].salas.add(x.s);
  }
  const l = Object.values(terras).map(T => { T.l = umPorConcerto(T.l).sort((a, b) => a.d.localeCompare(b.d)); const pt = new Set(T.l.flatMap(x => portugueses(x.c)));
    T.dist = Math.min(...T.l.map(x => x.dist)); T.pontos = T.l.length + pt.size * 0.8 + [...pt].filter(U.segue).length * 4 + new Set(T.l.map(x => x.d)).size * 0.5 - T.dist / 150; return T; })
    .filter(T => T.l.length >= 2).sort((a, b) => b.pontos - a.pontos).slice(0, 5);
  const ir = T => { const s = [...T.salas].filter(s => s.lat); const lat = s.reduce((t, x) => t + x.lat, 0) / s.length, lon = s.reduce((t, x) => t + x.lon, 0) / s.length;
    return `https://www.google.com/maps/dir/?api=1&destination=${lat.toFixed(5)},${lon.toFixed(5)}`; };
  el.innerHTML = `<div class="ficha ir">${cab}<p class="meta">A partir de ${e(o.nome.replace(/^perto de ti$/, "onde estás").replace(/^no distrito de /, ""))} · <button class="ic" data-ir="geo">mudar</button></p>${escolhas}
    ${l.length ? l.map(T => `<section class="ir-terra"><div class="ir-cab"><h2>${e(T.t)}</h2><p class="meta">${Math.round(T.dist)} km · ${plural(T.l.length, "concerto", "concertos")}</p></div>${bilhetes(T.l.slice(0, 4))}${T.l.length > 4 ? `<p class="meta">e mais ${T.l.length - 4}</p>` : ""}
      <div class="botoes"><a class="btn" href="${e(ir(T))}" target="_blank" rel="noopener"><svg><use href="#i-mapa"/></svg>Como lá chegar</a></div></section>`).join("")
      : `<div class="vazio">Não encontrámos terras com dois ou mais concertos neste fim de semana até esta distância. Experimenta outro fim de semana ou mais longe.</div>`}</div>`;
}

/* ---------- Oferecer um concerto ---------- */
let PR = null;
function presente() {
  PR ||= {passo: 0, gs: [], a: "", dist: "", ate: 90, max: 0};
  const el = $("v-ir");
  const cab = (t, n) => `<a class="volta" href="#ir">← Ir a concertos</a><div class="ir-cab"><h1>${t}</h1><p class="meta">${n} de 3</p></div><div class="este-barra" aria-hidden="true"><i style="width:${(n - 1) / 3 * 100}%"></i></div>`;
  if (PR.passo === 0) {
    const com = Object.keys(U.A).filter(a => U.proximas(a).length).sort((x, y) => U.A[x].n.localeCompare(U.A[y].n, "pt"));
    el.innerHTML = `<div class="ficha ir">${cab("De que música gosta?", 1)}<p class="meta">Escolhe até três.</p>
      <div class="ir-gens" id="ir-gens">${Object.entries(G.f).map(([k, n]) => `<button type="button" aria-pressed="${PR.gs.includes(k)}" data-g="${k}">${e(n)}</button>`).join("")}</div>
      <label class="ir-sel">Ou um músico de que gosta <input id="ir-pr-a" list="ir-pr-l" placeholder="Nome do músico ou banda" value="${e(PR.a ? U.A[PR.a]?.n : "")}"></label><datalist id="ir-pr-l">${com.map(a => `<option value="${e(U.A[a].n)}">`).join("")}</datalist>
      <div class="botoes"><button class="btn pri" data-ir="pr-seguinte">Seguinte</button></div></div>`;
  } else if (PR.passo === 1) {
    el.innerHTML = `<div class="ficha ir">${cab("Onde vive?", 2)}<div class="ir-ops">${distritos().map(d => `<button class="ir-op pequeno" data-ir-prd="${e(d)}"><b>${e(d)}</b></button>`).join("")}<button class="ir-op pequeno" data-ir-prd=""><b>Tanto faz</b></button></div><button class="ic ir-atras" data-ir="pr-atras">Voltar atrás</button></div>`;
  } else if (PR.passo === 2) {
    el.innerHTML = `<div class="ficha ir">${cab("Quanto queres gastar?", 3)}<div class="ir-ops">${[[20, "Até 20 €"], [40, "Até 40 €"], [80, "Até 80 €"], [0, "Tanto faz"]].map(([k, t]) => `<button class="ir-op" data-ir-prm="${k}"><b>${t}</b></button>`).join("")}</div><button class="ic ir-atras" data-ir="pr-atras">Voltar atrás</button></div>`;
  } else presenteFim();
}
function presenteFim() {
  const gs = new Set(PR.gs); if (PR.a && G.a[PR.a]) gs.add(G.a[PR.a]);
  const r = umPorConcerto(entre(U.somar(1), U.somar(PR.ate), null)).filter(x => (!PR.dist || x.s.dist === PR.dist) && x.c.b !== "esgotado");
  const pontos = x => { const g = gostosC(x.c), pt = portugueses(x.c), p = euros(x.c), link = x.c.u || x.c.pg || x.s.web;
    if (PR.max && p != null && p > PR.max) return -99;
    return (PR.a && (x.c.ar || []).includes(PR.a) ? 12 : 0) + ([...g].filter(y => gs.has(y)).length * 3) - (gs.size && ![...g].some(y => gs.has(y)) ? 6 : 0)
      + (pt.length ? 1 : 0) + (p ? 1.5 : p === 0 ? -1 : 0) + (link ? 1 : 0) + (x.c.i ? 0.4 : 0) - (U.pd(x.d) - U.pd(hoje())) / 864e5 / 120; };
  const l = r.map(x => [x, pontos(x)]).filter(y => y[1] > 0).sort((a, b) => b[1] - a[1]).map(y => y[0]);
  const v = new Set(), tres = l.filter(x => { const k = (x.c.ar || [])[0] || x.c.n; return !v.has(k) && v.add(k); }).slice(0, 3);
  const msg = x => `Tenho um presente para ti: vamos ver ${x.c.n}, ${dataLonga(x.d)}, ${x.s.n}${x.s.c && x.s.c !== x.s.n ? " (" + x.s.c + ")" : ""}?\n${location.origin}/concerto/${x.c.id}`;
  $("v-ir").innerHTML = `<div class="ficha ir"><a class="volta" href="#ir">← Ir a concertos</a><div class="ir-cab"><h1>${tres.length ? "O presente" : "Não encontrámos"}</h1></div>
    ${tres.length ? tres.map((x, i) => `${i === 1 ? `<h2>Ou então</h2>` : ""}${U.bilhete(x, true)}${i === 0 ? `<div class="botoes">${x.c.u || x.c.pg || x.s.web ? `<a class="btn palco" href="${e(x.c.u || (x.c.pg ? `https://lagenda.pt/e/${x.c.pg}.html` : x.s.web))}" target="_blank" rel="noopener">Comprar o bilhete</a>` : ""}<a class="btn" href="https://wa.me/?text=${encodeURIComponent(msg(x))}" target="_blank" rel="noopener">Dar a notícia pelo WhatsApp</a></div>` : ""}`).join("")
      : `<div class="vazio">Nos próximos três meses não há concertos com estas respostas. Experimenta outros géneros, «Tanto faz» no sítio ou mais dinheiro.</div>`}
    <div class="botoes"><button class="btn" data-ir="pr-outra">Mudar as respostas</button></div><p class="meta ir-nota">Confirma sempre a data e o preço na bilheteira antes de comprar.</p></div>`;
}

/* ---------- na página do concerto: «Antes do concerto» e «Vais sozinho?» ---------- */
const lembretes = () => U.le("ir-lembra", {});
const pushOn = () => !!U.le("push", "") && "Notification" in window && Notification.permission === "granted";
function lembrar(c, d, on) {
  const s = U.S[c.l] || {}, mh = /^(\d{1,2}h(\d{2})?)/.exec(c.h || "");
  return U.pushPedir({acao: "lembrar", c: c.id, d, t: c.n, h: mh ? mh[1] : "", s: s.n + (s.c && s.c !== s.n ? ", " + s.c : ""), on: on ? 1 : 0}).then(r => {
    if (r.erro || r.fim) return false;
    const l = lembretes(); if (on) l[c.id] = d; else delete l[c.id];
    for (const k in l) if (l[k] < hoje()) delete l[k];
    U.guarda("ir-lembra", l); return true;
  });
}
function antes(id) {
  const c = U.C.find(x => x.id === id), cx = $("v-evento")?.querySelector(".botoes");
  if (!c || !cx || $("ir-antes")) return;
  const d = c.d.find(x => x >= hoje()); if (!d || c.x) return;
  const s = U.S[c.l] || {}, arts = portugueses(c).slice(0, 3);
  const ponto = $("tu-vao") || cx;
  ponto.insertAdjacentHTML("afterend", `<section class="ir-antes" id="ir-antes"><h2>Antes do concerto</h2>
    <div class="ir-lemb" id="ir-lemb"></div><div id="ir-mus"></div></section>
    <section class="ir-so" id="ir-so"></section>`);
  // lembrete no dia (notificação neste aparelho)
  const lemb = () => { const el = $("ir-lemb"); if (!el) return; const on = lembretes()[c.id] === d, pend = U.le("ir-lembra-pend", "") === c.id;
    el.innerHTML = pushOn() ? `<button class="btn${on ? " on" : ""}" data-ir="lembrar" aria-pressed="${on}"><svg><use href="#i-sino"/></svg>${on ? "Lembramos-te no dia" : "Lembrar-me no dia"}</button><span class="meta">${on ? "Recebes uma notificação na manhã do concerto." : "Uma notificação neste aparelho na manhã do concerto."}</span>`
      : U.pushPossivel() ? `<button class="btn" data-acao="push-${e(arts.find(a => !U.segue(a)) || arts[0] || "*")}" data-ir="lembrar-pend"><svg><use href="#i-sino"/></svg>Lembrar-me no dia</button><span class="meta">${pend ? "Liga as notificações e fica marcado." : `Para te lembrarmos, ligamos as notificações neste aparelho${arts.length ? ` e passas a seguir ${e(U.A[arts.find(a => !U.segue(a)) || arts[0]].n)}` : ""}.`}</span>`
      : `<span class="meta">Para não te esqueceres, usa «Lembrar-me» acima para pôr no calendário.</span>`; };
  if (pushOn() && U.le("ir-lembra-pend", "") === c.id) { U.guarda("ir-lembra-pend", ""); lembrar(c, d, true).then(lemb); }
  lemb();
  // as músicas que costumam tocar (setlist.fm, como na página do músico)
  Promise.all(arts.map(a => U.alin(a).then(sf => [a, sf]))).then(r => {
    const el = $("ir-mus"); if (!el) return;
    const h = r.map(([a, sf]) => {
      const sets = (sf?.l || []).filter(x => x[6]?.length).slice(0, 12); if (!sets.length) return "";
      const conta = {}; for (const x of sets) for (const m of new Set(x[6].flatMap(([, ms]) => ms.map(y => Array.isArray(y) ? y[0] : y)))) conta[m] = (conta[m] || 0) + 1;
      const top = Object.entries(conta).sort((p, q) => q[1] - p[1]).slice(0, 12), ult = sets[0];
      if (top.length < 3) return "";
      return `<div class="ir-mus-a"><h3>As que ${e(U.A[a].n)} costuma tocar</h3><p class="meta">Nos últimos ${plural(sets.length, "concerto", "concertos")} com alinhamento; o último a ${e(dataCurta(ult[0]))} de ${U.pd(ult[0]).getFullYear()}, ${e(ult[1])}.</p>
        <ol class="top-mus">${top.map(([m, n]) => `<li>${e(m)} <small>${n}×</small></li>`).join("")}</ol><p class="credito"><a href="#a-${e(a)}">Ouvir e ver o último alinhamento</a> · <a href="https://www.setlist.fm/" target="_blank" rel="noopener">setlist.fm</a></p></div>`;
    }).join("");
    el.innerHTML = h;
  });
  sozinho(c, d);
}
function sozinho(c, d) {
  const el = $("ir-so"); if (!el) return;
  json(`ir.php?s=${encodeURIComponent(c.id)}&id=${U.meuId()}`).then(r => {
    if (!$("ir-so")) return;
    const n = r.n || 0, eu = r.eu, de = Object.entries(r.de || {}).sort((a, b) => b[1] - a[1]);
    el.innerHTML = `<h2>Vais sozinho?</h2>
      ${eu ? `<p class="ir-txt">${n > 1 ? `<b>${plural(n - 1, "outra pessoa vai", "outras pessoas vão")}</b> sozinhas a este concerto.` : "Para já, és a única pessoa a dizer que vai sozinha. Volta mais perto do dia."}</p>
        ${de.length ? `<p class="meta">De onde vêm: ${de.map(([z, k]) => `${e(z)} (${k})`).join(", ")}. Quem vem do mesmo sítio pode combinar boleia à entrada.</p>` : ""}
        ${n > 1 ? `<p class="meta">Encontro Musitu: à entrada, 20 minutos antes. Abre o ecrã de encontro e segura o telemóvel à vista.</p><div class="botoes"><button class="btn pri" data-ir="ecra">Ecrã de encontro</button><button class="btn" data-ir="so-nao">Já não vou sozinho</button></div>`
          : `<div class="botoes"><button class="btn" data-ir="so-nao">Já não vou sozinho</button></div>`}`
      : `<p class="ir-txt">${n ? `${plural(n, "pessoa já disse", "pessoas já disseram")} que vai sozinha.` : "Marca, e vês quantas pessoas também vão sozinhas."} Não guardamos quem és: só uma contagem e o distrito, se o quiseres dizer.</p>
        <div class="ir-onde"><label class="ir-sel">De onde vens? <select id="ir-so-de"><option value="">Prefiro não dizer</option>${distritos().map(z => `<option${z === (origem()?.dist || "") ? " selected" : ""}>${e(z)}</option>`).join("")}</select></label><button class="btn" data-ir="so-sim">Vou sozinho</button></div>`}
      <p class="meta ir-nota">Encontra-te sempre em sítios com gente e não partilhes dados pessoais com quem não conheces.</p>`;
    el.dataset.c = c.id;
  });
}
function ecra(c) {
  const d = document.createElement("dialog"); d.className = "ir-ecra";
  d.innerHTML = `<form method="dialog"><p class="ir-ecra-m">musi<span>tu</span></p><p>${e(c.n)}</p><p class="meta">Vou sozinho. Vamos juntos?</p><button class="btn" value="x">Fechar</button></form>`;
  document.body.append(d); d.showModal(); d.addEventListener("close", () => d.remove());
  try { d.requestFullscreen?.().catch(() => {}); } catch (x) {}
}

/* ---------- ligações ---------- */
const sub = () => location.hash.slice(1).split("?")[0];
document.addEventListener("click", async ev => {
  const v = $("v-ir"), ver = !v?.hidden, evOn = !$("v-evento")?.hidden;
  const t = ev.target.closest("[data-ir],[data-ir-dia],[data-ir-amb],[data-ir-km],[data-ir-esc],[data-ir-ekm],[data-ir-prd],[data-ir-prm],[data-g]");
  // «Vou» na página do concerto (tu.js): com notificações ligadas, o lembrete do dia fica marcado sozinho
  if (evOn && ev.target.closest(".tu-vou")) { const c = U.C.find(x => "#e-" + x.id === location.hash), d = c?.d.find(x => x >= hoje());
    if (c && d && pushOn()) setTimeout(() => { const vai = !!U.le("vou", {})[c.id]; if (vai !== (lembretes()[c.id] === d)) lembrar(c, d, vai).then(() => { const b = $("ir-lemb"); if (b) antesLemb(c); }); }, 50); }
  if (!t) return;
  const k = t.dataset;
  if (k.g && t.closest("#ir-gens")) { const on = t.getAttribute("aria-pressed") !== "true", max = sub() === "ir-presente" ? 3 : 4;
    if (on && t.parentElement.querySelectorAll("[aria-pressed=true]").length >= max) return U.aviso(`Até ${max}`); t.setAttribute("aria-pressed", on); return; }
  const a = k.ir;
  if (a === "geo") { try { const o = await localizar(); if (sub() === "ir-fds") { F.o = o; F.passo = 1; } } catch (x) { const m = $("ir-msg"); if (m) m.textContent = x; else U.aviso(x); return; } return Ir.vista("ir", sub()); }
  if (a === "fds-aqui") { F.o = origem(); F.passo = 1; return fds(); }
  if (k.irDia) { F.dias = k.irDia.split(","); F.passo = 2; return fds(); }
  if (k.irAmb) { F.amb = k.irAmb; F.passo = 3; F.pag = 0; return fds(); }
  if (a === "fds-atras") { F.passo = Math.max(0, F.passo - 1); return fds(); }
  if (a === "fds-mais") { F.pag++; fdsFim(); return scrollTo(0, 0); }
  if (a === "fds-outra") { F.passo = 0; return fds(); }
  if (k.irKm) { U.guarda("ir-km-faltam", +k.irKm); return faltam(); }
  if (k.irEsc) { U.guarda("ir-esc-fds", +k.irEsc); return escapadinha(); }
  if (k.irEkm) { U.guarda("ir-esc-km", +k.irEkm); return escapadinha(); }
  if (a === "grupo-novo") return grupoNovo();
  if (a === "grupo-juntar" && GR) return grupoJuntar(GR.g, [...document.querySelectorAll("#ir-gens [aria-pressed=true]")].map(b => b.dataset.g), ($("ir-nome")?.value || "").trim());
  if (a === "grupo-este" && GR) { U.guarda("ir-grupo-pend", {g: GR.g, n: ($("ir-nome")?.value || "").trim(), gs: [...document.querySelectorAll("#ir-gens [aria-pressed=true]")].map(b => b.dataset.g)}); location.hash = "este"; return; }
  if (a === "grupo-sair" && GR) { await post("ir.php", {acao: "grupo-sair", g: GR.g, id: U.meuId()}); U.guarda("ir-grupos", meusGrupos().filter(x => x.g !== GR.g)); U.aviso("Saíste do grupo"); location.hash = "ir-amigos"; return; }
  if (a === "grupo-partilhar" && GR) { const u = ligGrupo(GR.g); if (navigator.share) navigator.share({title: "Vamos a um concerto?", text: "Diz de que músicos gostas e o Musitu mostra os concertos que agradam a todos.", url: u}).catch(() => {}); else U.copiar(u, "Ligação copiada"); return; }
  if (a === "pr-seguinte") { PR.gs = [...document.querySelectorAll("#ir-gens [aria-pressed=true]")].map(b => b.dataset.g); const n = U.norm($("ir-pr-a").value.trim());
    PR.a = n ? Object.keys(U.A).find(x => U.norm(U.A[x].n) === n) || "" : ""; if (!PR.gs.length && !PR.a) return U.aviso("Escolhe um género ou um músico"); PR.passo = 1; return presente(); }
  if (k.irPrd !== undefined) { PR.dist = k.irPrd; PR.passo = 2; return presente(); }
  if (k.irPrm !== undefined) { PR.max = +k.irPrm; PR.passo = 3; return presente(); }
  if (a === "pr-atras") { PR.passo = Math.max(0, PR.passo - 1); return presente(); }
  if (a === "pr-outra") { PR.passo = 0; return presente(); }
  // página do concerto
  const c = evOn && U.C.find(x => "#e-" + x.id === location.hash), d = c && c.d.find(x => x >= hoje());
  if (!c || !d) return;
  if (a === "lembrar") { const on = lembretes()[c.id] !== d; if (await lembrar(c, d, on)) U.aviso(on ? "Lembramos-te na manhã do concerto" : "Lembrete tirado"); else U.aviso("Não foi possível. Liga outra vez as notificações."); return antesLemb(c); }
  if (a === "lembrar-pend") { U.guarda("ir-lembra-pend", c.id); const espera = (n = 0) => { if (pushOn()) { U.guarda("ir-lembra-pend", ""); lembrar(c, d, true).then(() => antesLemb(c)); } else if (n < 60) setTimeout(() => espera(n + 1), 1000); }; espera(); return; }
  if (a === "so-sim" || a === "so-nao") { const r = await post("ir.php", {acao: "sozinho", c: c.id, id: U.meuId(), on: a === "so-sim" ? 1 : 0, de: $("ir-so-de")?.value || ""}); if (!r.ok) return U.aviso(r.erro || "Não foi possível."); return sozinho(c, d); }
  if (a === "ecra") return ecra(c);
});
document.addEventListener("submit", ev => { if (ev.target.closest(".ir-juntar")) ev.preventDefault(); });
function antesLemb(c) { const el = $("ir-antes"); if (!el) return; el.remove(); $("ir-so")?.remove(); antes(c.id); }

window.Ir = {
  vista(v, h) {
    if (v === "generos") return convite();
    if (v === "evento") return setTimeout(() => antes(h.slice(2)), 0);
    if (v === "seguidos") {
      const p = U.le("ir-grupo-pend", null);  // voltou do «Este ou este?» a meio de combinar com amigos
      if (p?.g) { U.guarda("ir-grupo-pend", null); location.replace("#ir-amigos-" + p.g); prepara().then(() => grupoJuntar(p.g, p.gs || [], p.n || "")); return; }
      return setTimeout(faltamConvite, 0);
    }
    if (v !== "ir") return;
    const el = $("v-ir"); if (!el) return;
    if (!U.C.length) { el.innerHTML = carrega; return; }
    prepara().then(() => {
      const s = sub(); if (!s.startsWith("ir")) return;
      if (s === "ir-fds") fds(); else if (s === "ir-amigos") amigos(""); else if (s.startsWith("ir-amigos-")) amigos(s.slice(10));
      else if (s === "ir-faltam") faltam(); else if (s === "ir-escapadinha") escapadinha(); else if (s === "ir-presente") presente(); else entrada();
    });
  }
};
if (U.C.length) { const h = sub(); window.Ir.vista(h === "ir" || h.startsWith("ir-") ? "ir" : !h || h === "inicio" ? "generos" : h.startsWith("e-") ? "evento" : h, h); }
}
