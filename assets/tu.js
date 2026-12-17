/* «Tu e os teus músicos»: o que é teu no Musitu.
   - «Os teus músicos» (#seguidos): novidades desde a última visita, recados, concertos a que vais, «Estiveste lá?»,
     próximos concertos, apoia os teus, porque segues X, diário de concertos.
   - Encher a lista: escolher por género, ListenBrainz, Last.fm (lastfm.php) ou o ficheiro de dados do Spotify (lido só no navegador).
   - Concerto: «Vou» (vou.php conta, sem saber quem), «Estive lá», «Vens?» por WhatsApp.
   - Página do músico: recado do músico (recado.php), «Apoia», convite para o músico, selo «Está no Musitu».
   - Página inicial: «Os teus músicos» por cima dos géneros, para quem já segue alguém.
   Lê o estado de app.js por window.MU; app.js chama Tu.vista(v, h) no fim de cada rota(). Tudo o que é pessoal fica no navegador (localStorage). */
{
const U = window.MU;
const $ = id => document.getElementById(id);
const e = s => U.esc(s);
const hoje = () => U.somar(0);
const nomeDia = d => { const x = U.pd(d); return `${U.W[x.getDay()]} ${x.getDate()} ${U.M[x.getMonth()]}`; };
let vou = U.le("vou", {});        // id do concerto → {n, d, s, t, ar, lat, lon}
let diario = U.le("diario", {});  // id|dia → {n, d, s, t, ar, lat, lon}
let nao = U.le("nao-estive", {}); // perguntas «Estiveste lá?» respondidas com não
const gVou = () => U.guarda("vou", vou), gDiario = () => U.guarda("diario", diario);
const snap = (c, d) => { const s = U.S[c.l] || {}; return {n: c.n, d, s: s.n || "", t: s.c || "", ar: (c.ar || []).filter(a => U.A[a]), lat: s.lat || null, lon: s.lon || null, id: c.id}; };
const dataDe = c => { const h = hoje(); return c.d.find(x => x >= h) || c.d[c.d.length - 1]; };
const plural = (n, um, v) => `${n} ${n === 1 ? um : v}`;
const json = u => fetch(u, {cache: "no-store"}).then(r => r.ok ? r.json() : {}).catch(() => ({}));

/* ---------- «Vou», «Estive lá» e «Vens?» na página do concerto ---------- */
function vensLink(c, d) {
  const s = U.S[c.l] || {}, x = U.pd(d);
  const t = `Vens? ${c.n}, ${U.WW[x.getDay()]} ${x.getDate()} de ${U.MM[x.getMonth()]}, ${s.n || ""}${s.c && s.c !== s.n ? " (" + s.c + ")" : ""}\n${location.origin}/concerto/${c.id}`;
  return "https://wa.me/?text=" + encodeURIComponent(t);
}
function marcarVou(c, d, on) {
  if (on) vou[c.id] = snap(c, d); else delete vou[c.id]; gVou();
  fetch("vou.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({c: c.id, id: U.meuId(), on: on ? 1 : 0})}).catch(() => {});
}
function marcarEstive(x, on) { const k = x.id + "|" + x.d; if (on) diario[k] = x; else delete diario[k]; gDiario(); }
function evento(id) {
  const c = U.C.find(x => x.id === id), cx = $("v-evento")?.querySelector(".botoes"); if (!c || !cx || cx.querySelector(".tu-vou")) return;
  const d = dataDe(c), passou = d < hoje(), k = c.id + "|" + d;
  const b = document.createElement("span"); b.className = "tu-ev";
  const desenha = n => {
    const on = passou ? !!diario[k] : !!vou[c.id];
    b.innerHTML = `<button class="btn tu-vou ${on ? "on" : ""}" aria-pressed="${on}">${passou ? (on ? "✓ Estive lá" : "Estive lá") : (on ? "✓ Vou" : "Vou")}</button>${passou ? "" : `<a class="btn" href="${e(vensLink(c, d))}" target="_blank" rel="noopener">Vens?</a>`}`;
    const p = $("tu-vao"); if (p) p.textContent = n > 0 && !passou ? `${plural(n, "pessoa vai", "pessoas vão")} a este concerto` : "";
  };
  cx.prepend(b);
  cx.insertAdjacentHTML("afterend", `<p class="meta tu-vao" id="tu-vao"></p>`);
  let n = 0; desenha(0);
  if (!passou) json("vou.php?c=" + encodeURIComponent(c.id)).then(r => { n = r[c.id] || 0; desenha(n); });
  b.addEventListener("click", ev => {
    if (!ev.target.closest(".tu-vou")) return;
    if (passou) { marcarEstive(snap(c, d), !diario[k]); U.aviso(diario[k] ? "Guardado no teu diário de concertos" : "Tirado do teu diário"); desenha(n); return; }
    const on = !vou[c.id]; marcarVou(c, d, on); n = Math.max(0, n + (on ? 1 : -1)); desenha(n);
    U.aviso(on ? "Boa! Está em «Os teus músicos». Depois do concerto guardamos no teu diário." : "Já não vais");
    if (on) for (const a of c.ar || []) if (U.A[a] && !U.segue(a)) { b.insertAdjacentHTML("beforeend", `<button class="btn" data-seg="${e(a)}">Seguir ${e(U.A[a].n)}</button>`); break; }
  });
}

/* ---------- página do músico ---------- */
function apoiaHTML(a) {
  const v = U.A[a], l = [["bc", "Comprar no Bandcamp", x => /^https?:/.test(x) ? x : `https://${x}.bandcamp.com/`], ["loja", "Loja e merch", x => x], ["pat", "Apoio mensal", x => x]].filter(([k]) => v[k]);
  if (!l.length) return "";
  return `<section class="tu-apoia"><h2>Apoia ${e(v.n)}</h2><p class="meta">O dinheiro vai direto para quem faz a música.</p><div class="botoes">${l.map(([k, t, f]) => `<a class="btn" href="${e(f(v[k]))}" target="_blank" rel="noopener">${t}</a>`).join("")}</div></section>`;
}
function recadoHTML(a, r, dono) {
  const x = r.d.slice(0, 10), y = U.pd(x);
  return `<div class="tu-rec"><small>Recado de ${e(U.A[a]?.n || a)} · ${y.getDate()} ${U.M[y.getMonth()]}${r.z ? " · para quem é de " + e(r.z) : ""}</small><p>${e(r.t)}</p>${dono ? `<button class="ic" data-apagar="${e(r.d)}">Apagar</button>` : ""}</div>`;
}
function selo(a) {
  const v = U.A[a], p = U.proximas(a)[0], cv = document.createElement("canvas"); cv.width = cv.height = 1080;
  const g = cv.getContext("2d"), F = "Outfit, system-ui, sans-serif";
  g.fillStyle = "#fff"; g.fillRect(0, 0, 1080, 1080);
  g.fillStyle = "#111"; g.font = `800 64px ${F}`; g.fillText("musitu", 90, 150);
  g.fillStyle = "#ff3b30"; g.beginPath(); g.ellipse(330, 128, 18, 13, -0.38, 0, 7); g.fill();
  g.fillStyle = "#111"; g.font = `400 46px ${F}`; g.fillText("Estamos no Musitu", 90, 470);
  let fs = 110; g.font = `800 ${fs}px ${F}`; while (g.measureText(v.n).width > 900 && fs > 50) { fs -= 6; g.font = `800 ${fs}px ${F}`; }
  g.fillText(v.n, 90, 470 + fs + 20);
  g.font = `400 40px ${F}`; g.fillStyle = "#555";
  if (p) { const x = U.pd(p.d); g.fillText(`Próximo concerto: ${x.getDate()} de ${U.MM[x.getMonth()]}, ${p.s.c || p.s.n}`.slice(0, 48), 90, 760); }
  g.fillStyle = "#111"; g.font = `600 44px ${F}`; g.fillText(`${location.host}/${a}`, 90, 960);
  g.fillStyle = "#ff3b30"; g.fillRect(90, 990, 120, 8);
  const l = document.createElement("a"); l.download = `musitu-${a}.png`; l.href = cv.toDataURL("image/png"); l.click();
}
function convite(a) {
  const v = U.A[a];
  return `Olá! Sou vosso fã e encontrei a vossa página no Musitu, o site com os concertos de todos os músicos portugueses: ${location.origin}/${a}\n\nSe carregarem em «Esta página é minha», ganham o selo «Verificado», podem pôr concertos e fotos e escrever recados a quem vos segue. É gratuito.`;
}
function artista(a) {
  const v = U.A[a], f = $("v-artista"); if (!v || !f || f.querySelector(".tu-feito")) return;
  f.querySelector(".ficha")?.insertAdjacentHTML("afterbegin", `<i class="tu-feito" hidden></i>`);
  const dono = U.EU.artistas?.includes(a);
  // «Apoia»: depois das ligações (ou antes de «Ouvir»)
  const ap = apoiaHTML(a); if (ap) $("ouvir")?.insertAdjacentHTML("beforebegin", ap);
  // recado mais recente, por baixo dos botões
  $("segs")?.insertAdjacentHTML("afterend", `<div id="tu-recados"></div>`);
  const leva = f.querySelectorAll("section.leva"), proj = leva[leva.length - 1];
  if (!v.fim && leva[0]?.querySelector(".leva-g")) leva[0].querySelector(".leva-g").insertAdjacentHTML("beforeend", `<div><b>Selo «Está no Musitu»</b><p>Uma imagem para o Instagram, com o endereço da vossa página.</p><button class="btn" id="tu-selo">Descarregar imagem</button></div>`);
  if (dono && proj) {
    const dists = [...new Set(Object.values(U.S).map(s => s.dist).filter(Boolean))].sort((x, y) => x.localeCompare(y, "pt"));
    proj.insertAdjacentHTML("beforeend", `<form class="tu-form" id="tu-rform"><h3>Recado a quem te segue</h3>
      <p class="meta">Aparece aqui na tua página, na página «Os teus músicos» de quem te segue e como notificação no telemóvel de quem ligou os avisos. Por exemplo: «Disco novo em março» ou «Faltam 30 bilhetes para Braga».</p>
      <textarea name="t" maxlength="400" rows="3" required placeholder="Escreve o teu recado"></textarea>
      <label>Para quem<select name="z"><option value="">Toda a gente que te segue</option>${dists.map(d => `<option>${e(d)}</option>`).join("")}</select></label>
      <div class="botoes"><button class="btn pri">Enviar recado</button></div><p class="meta" id="tu-rmsg"></p></form><p class="meta" id="tu-vouconta"></p>`);
    const ids = U.proximas(a).map(x => x.c.id);
    if (ids.length) json("vou.php?c=" + ids.slice(0, 150).map(encodeURIComponent).join(",")).then(r => { const n = Object.values(r).reduce((s, x) => s + x, 0); if (n && $("tu-vouconta")) $("tu-vouconta").textContent = `Nos teus próximos concertos, ${plural(n, "pessoa já disse", "pessoas já disseram")} «Vou».`; });
    $("tu-rform").addEventListener("submit", ev => {
      ev.preventDefault(); const fd = new FormData(ev.target); $("tu-rmsg").textContent = "A enviar…";
      fetch("recado.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({a, t: fd.get("t"), z: fd.get("z")})}).then(r => r.json()).then(r => {
        if (r.erro) { $("tu-rmsg").textContent = r.erro; return; }
        $("tu-rmsg").textContent = `Recado publicado${r.notificados ? `, e enviado para ${plural(r.notificados, "telemóvel", "telemóveis")}` : ""}.`; ev.target.reset(); recados();
      }).catch(() => { $("tu-rmsg").textContent = "Não foi possível enviar. Tenta outra vez."; });
    });
  } else if (proj && !v.fim && !U.ED[a]?.verificado) {
    proj.insertAdjacentHTML("beforeend", `<p class="meta tu-conv">Conheces alguém deste projeto? <a href="#" id="tu-conv">Copia um convite</a> e manda-lho por mensagem.</p>`);
  }
  $("tu-selo")?.addEventListener("click", () => selo(a));
  $("tu-conv")?.addEventListener("click", ev => { ev.preventDefault(); U.copiar(convite(a), "Convite copiado. Cola-o numa mensagem para a banda."); });
  const recados = () => json("recado.php?a=" + encodeURIComponent(a)).then(r => {
    const l = r[a] || [], el = $("tu-recados"); if (!el) return;
    el.innerHTML = l.length ? recadoHTML(a, l[0], dono) + (dono ? l.slice(1).map(x => recadoHTML(a, x, true)).join("") : "") : "";
    el.onclick = ev => { const b = ev.target.closest("[data-apagar]"); if (!b) return;
      fetch("recado.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({a, apagar: b.dataset.apagar})}).then(recados); };
  });
  recados();
}

/* ---------- encher a lista ---------- */
let NOMES = null;
function porNome() {
  if (NOMES) return NOMES; NOMES = new Map(); const O = ORD || {};
  for (const [k, v] of Object.entries(U.A)) { const n = U.norm(v.n).replace(/[^a-z0-9]+/g, " ").trim(); if (n.length < 3) continue; const o = NOMES.get(n); if (!o || (O[k]?.[0] || 0) > (O[o]?.[0] || 0)) NOMES.set(n, k); }
  return NOMES;
}
let ORD = null;
const prepara = () => Promise.all([U.generosJ(), U.carregaOrd()]).then(([g, o]) => { ORD = o || {}; return g || {}; });
function encher(onde) {
  const d = document.createElement("dialog"); d.className = "folha tu-encher";
  d.innerHTML = `<form method="dialog"><h2>Junta os teus músicos</h2>
    <div class="tu-tabs" role="tablist"><button type="button" data-tab="g" aria-selected="true">Por género</button><button type="button" data-tab="o" aria-selected="false">Do que já ouves</button></div>
    <div id="tu-tg"><p class="meta">Escolhe um género e toca nos músicos de que gostas.</p><div class="tu-gens" id="tu-gens"><span class="meta">A carregar…</span></div><div class="tu-esc" id="tu-esc"></div></div>
    <div id="tu-to" hidden>
      <label>ListenBrainz<span class="tu-linha"><input id="tu-lb" placeholder="O teu utilizador" autocomplete="off"><button type="button" class="btn" id="tu-blb">Procurar</button></span></label>
      <label>Last.fm<span class="tu-linha"><input id="tu-lf" placeholder="O teu utilizador" autocomplete="off"><button type="button" class="btn" id="tu-blf">Procurar</button></span></label>
      <label>Spotify<span class="meta" style="display:block">No Spotify, em Conta → Privacidade, pede «Os teus dados». Quando chegar o email, escolhe aqui o ficheiro .zip (ou os .json lá de dentro). O ficheiro é lido só neste aparelho e não é enviado para lado nenhum.</span><input type="file" id="tu-sp" accept=".zip,.json,application/zip,application/json" multiple></label>
      <p class="meta" id="tu-omsg"></p><div class="tu-esc" id="tu-res"></div></div>
    <div class="acoes"><button class="btn pri" value="ok">Feito</button></div></form>`;
  document.body.append(d); d.showModal();
  d.addEventListener("close", () => { d.remove(); U.rota(); });
  d.querySelector(".tu-tabs").onclick = ev => { const b = ev.target.closest("[data-tab]"); if (!b) return;
    for (const x of d.querySelectorAll("[data-tab]")) x.setAttribute("aria-selected", x === b); $("tu-tg").hidden = b.dataset.tab !== "g"; $("tu-to").hidden = b.dataset.tab !== "o"; };
  // seguir sem mudar de página (alternar() de app.js volta a desenhar a página por trás: só no fim)
  const segAqui = a => { const on = !U.segue(a); const s = U.seg; if (on) s.push(a); else s.splice(s.indexOf(a), 1); U.guarda("seguidos", s);
    fetch("seguir.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify({a, id: U.meuId(), on: on ? 1 : 0, dist: U.distLocal(), conc: U.st.local?.conc || ""})}).catch(() => {});
    U.sincAvisos({a, on: on ? 1 : 0}); U.pushPedir({acao: "seguir", a, on: on ? 1 : 0}); return on; };
  const cartoes = l => l.map(a => `<button type="button" class="tu-c ${U.segue(a) ? "on" : ""}" data-a="${e(a)}" aria-pressed="${U.segue(a)}"><span class="ft">${U.retrato(a)}</span><b>${e(U.A[a].n)}</b></button>`).join("");
  d.addEventListener("click", ev => { const b = ev.target.closest(".tu-c"); if (!b) return; const on = segAqui(b.dataset.a); b.classList.toggle("on", on); b.setAttribute("aria-pressed", on); });
  prepara().then(g => {
    const F = g.f || {}, cont = {}; for (const [k, x] of Object.entries(g.a || {})) if (U.A[k]) cont[x] = (cont[x] || 0) + 1;
    const gens = Object.keys(F).filter(k => cont[k] >= 5).sort((x, y) => cont[y] - cont[x]);
    $("tu-gens").innerHTML = gens.map(k => `<button type="button" data-g="${e(k)}">${e(F[k])}</button>`).join("");
    $("tu-gens").onclick = ev => { const b = ev.target.closest("[data-g]"); if (!b) return; for (const x of $("tu-gens").children) x.setAttribute("aria-pressed", x === b);
      const k = b.dataset.g, l = Object.keys(U.A).filter(a => !U.A[a].fim && (g.a[a] === k || (g.m?.[a] || []).includes(k))).sort((x, y) => (ORD[y]?.[0] || 0) - (ORD[x]?.[0] || 0)).slice(0, 48);
      $("tu-esc").innerHTML = cartoes(l); };
    if (onde === "o") d.querySelector('[data-tab="o"]').click();
  });
  const mostra = (l, origem) => {
    const vistos = [...new Set(l)].filter(a => U.A[a]);
    $("tu-omsg").textContent = vistos.length ? `Encontrámos ${plural(vistos.length, "músico português", "músicos portugueses")} ${origem}. Toca para seguir ou deixar de seguir.` : `Não encontrámos músicos portugueses ${origem}.`;
    for (const a of vistos) if (!U.segue(a)) segAqui(a);
    $("tu-res").innerHTML = cartoes(vistos);
  };
  const casar = nomes => { const m = porNome(); return nomes.map(n => m.get(U.norm(n).replace(/[^a-z0-9]+/g, " ").trim())).filter(Boolean); };
  $("tu-blb").onclick = () => { const u = $("tu-lb").value.trim(); if (!u) return; $("tu-omsg").textContent = "A procurar…";
    prepara().then(() => fetch(`https://api.listenbrainz.org/1/stats/user/${encodeURIComponent(u)}/artists?count=1000&range=all_time`)).then(r => r.ok ? r.json() : Promise.reject(r.status)).then(j => {
      const porMb = {}; for (const [k, v] of Object.entries(U.A)) if (v.mb) porMb[v.mb] = k;
      const l = (j.payload?.artists || []).flatMap(x => { const m = (x.artist_mbids || [x.artist_mbid]).map(y => porMb[y]).filter(Boolean); return m.length ? m : casar([x.artist_name]); });
      mostra(l, "no teu ListenBrainz"); }).catch(s => { $("tu-omsg").textContent = s === 404 ? "Não encontrámos esse utilizador no ListenBrainz." : s === 204 ? "O ListenBrainz ainda não tem estatísticas desse utilizador." : "O ListenBrainz não respondeu. Tenta mais tarde."; }); };
  $("tu-blf").onclick = () => { const u = $("tu-lf").value.trim(); if (!u) return; $("tu-omsg").textContent = "A procurar… (pode demorar uns segundos)";
    prepara().then(() => fetch("lastfm.php?u=" + encodeURIComponent(u))).then(r => r.json()).then(j => { if (j.erro) { $("tu-omsg").textContent = j.erro; return; } mostra(casar(j.nomes || []), "no teu Last.fm"); })
      .catch(() => { $("tu-omsg").textContent = "O Last.fm não respondeu. Tenta mais tarde."; }); };
  $("tu-sp").onchange = async ev => {
    const fs = [...ev.target.files]; if (!fs.length) return; $("tu-omsg").textContent = "A ler o ficheiro…";
    try {
      await prepara(); const textos = [];
      for (const f of fs) {
        if (/\.zip$/i.test(f.name)) {
          if (!window.JSZip) await new Promise((ok, falha) => { const s = document.createElement("script"); s.src = "https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"; s.onload = ok; s.onerror = falha; document.head.append(s); });
          const z = await JSZip.loadAsync(f);
          for (const n of Object.keys(z.files)) if (/(StreamingHistory|Streaming_History|YourLibrary|Playlist)[^/]*\.json$/i.test(n)) textos.push(await z.files[n].async("string"));
        } else textos.push(await f.text());
      }
      const conta = {};
      const anda = x => { if (Array.isArray(x)) return x.forEach(anda); if (!x || typeof x !== "object") return;
        const n = x.artistName || x.master_metadata_album_artist_name || x.artist; if (typeof n === "string") conta[n] = (conta[n] || 0) + 1;
        for (const v of Object.values(x)) if (v && typeof v === "object") anda(v); };
      for (const t of textos) { try { anda(JSON.parse(t)); } catch (x) {} }
      const nomes = Object.entries(conta).filter(([, c]) => c >= 2).sort((x, y) => y[1] - x[1]).map(([n]) => n);
      mostra(casar(nomes), "no que ouves no Spotify");
    } catch (x) { $("tu-omsg").textContent = "Não conseguimos ler esse ficheiro. Escolhe o .zip que o Spotify te mandou."; }
  };
}

/* ---------- «Os teus músicos» ---------- */
let antes = null;  // concertos dos teus músicos já vistos na visita anterior (para «Novidades»)
function seguidos() {
  const el = $("v-seguidos"); if (!el) return;
  const lista = U.seg.filter(a => U.A[a]), h = hoje();
  // gostos do «Este ou este?» (assets/este.js): à parte de seguir
  const gostos = U.le("gostos", []).filter(a => U.A[a] && !U.segue(a)).reverse();
  const gostosHTML = gostos.length ? `<section class="tu-sec" id="tu-gostos"><h2>Os teus gostos <small>do «Este ou este?», sem seguir</small></h2><p class="meta">Só neste aparelho. Abre um para o seguires, se quiseres. <button class="ic tu-esquecer" data-gostos="esquecer">Esquecer os gostos</button></p><div class="fila retratos">${gostos.slice(0, 40).map(a => { const n = U.proximas(a).length; return U.cartao(a, n ? plural(n, "concerto", "concertos") : U.A[a].terra || ""); }).join("")}</div><p class="meta"><a href="#este">Mais «Este ou este?»</a></p></section>` : "";
  if (!lista.length) {
    el.innerHTML = `<div class="ficha tu-meus"><div class="cab"><h1>Os teus músicos</h1></div>
      <p class="bio">Segue os músicos de que gostas: os concertos deles aparecem aqui, avisamos-te quando anunciarem datas novas e recebes os recados que eles deixarem.</p>
      <div class="botoes"><a class="btn pri" href="#este">Este ou este?</a><button class="btn" data-tu="encher-g">Escolher por género</button><button class="btn" data-tu="encher-o">Importar do Spotify, Last.fm ou ListenBrainz</button><a class="btn" href="#artistas">Procurar músicos</a></div>${gostosHTML}${diarioHTML()}</div>`;
    return;
  }
  const r = lista.flatMap(U.proximas).sort((x, y) => x.d.localeCompare(y.d));
  const ids = [...new Set(r.map(x => x.c.id))];
  if (antes === null) { antes = new Set(U.le("vistos-meus", ids)); U.guarda("vistos-meus", ids); }
  const novos = r.filter(x => !antes.has(x.c.id)).filter((x, i, l) => l.findIndex(y => y.c === x.c) === i);
  // «Vou»: os que ainda vêm; «Estiveste lá?»: os que já passaram
  const vaiA = Object.values(vou).filter(x => x.d >= h).sort((x, y) => x.d.localeCompare(y.d));
  const perg = Object.values(vou).filter(x => x.d < h && !diario[x.id + "|" + x.d] && !nao[x.id + "|" + x.d]);
  const apoia = lista.filter(a => U.A[a].bc || U.A[a].loja || U.A[a].pat).slice(0, 12);
  const bt = x => { const c = U.C.find(y => y.id === x.id); return c ? U.bilhete({c, s: U.S[c.l], d: x.d, dist: null}, true) : `<div class="tu-mini"><b>${e(nomeDia(x.d))}</b> ${e(x.n)} · ${e(x.s)}</div>`; };
  el.innerHTML = `<div class="ficha tu-meus"><div class="cab"><div><h1>Os teus músicos</h1><p class="meta">${plural(lista.length, "músico", "músicos")} · ${plural(ids.length, "concerto marcado", "concertos marcados")}</p></div>
    <div class="botoes"><button class="btn" data-tu="encher-g">Juntar músicos</button></div></div>
    ${perg.length ? `<section class="tu-sec"><h2>Estiveste lá?</h2>${perg.map(x => `<div class="tu-perg"><span><b>${e(x.n)}</b> · ${e(nomeDia(x.d))} · ${e(x.s)}</span><span><button class="btn pri" data-sim="${e(x.id + "|" + x.d)}">Sim</button> <button class="btn" data-nao="${e(x.id + "|" + x.d)}">Não</button></span></div>`).join("")}</section>` : ""}
    ${novos.length ? `<section class="tu-sec"><h2>Novidades <small>${plural(novos.length, "concerto novo", "concertos novos")} desde a última visita</small></h2>${novos.slice(0, 12).map(x => U.bilhete(x, true)).join("")}</section>` : ""}
    <section class="tu-sec" id="tu-recs" hidden><h2>Recados</h2><div></div></section>
    ${vaiA.length ? `<section class="tu-sec"><h2>Vais a</h2>${vaiA.map(bt).join("")}</section>` : ""}
    <section class="tu-sec"><h2>Próximos concertos</h2>${r.slice(0, 40).map(x => U.bilhete(x, true)).join("") || `<div class="vazio">Nenhum dos músicos que segues tem concertos marcados por agora. Avisamos-te quando houver.</div>`}${r.length > 40 ? `<p class="meta">E mais ${r.length - 40}. Vê cada músico em baixo.</p>` : ""}</section>
    ${U.convitePush()}
    <div class="convite" style="margin-top:32px"><div><h2>Avisos por email</h2><p>Recebe um email quando algum destes músicos anunciar um concerto.</p></div><button class="btn${U.pushPossivel() ? "" : " pri"}" data-acao="email-*">Quero receber avisos</button></div>
    <section class="tu-sec" id="tu-porque" hidden><h2>Porque segues…</h2><div class="fila retratos"></div></section>
    ${apoia.length ? `<section class="tu-sec"><h2>Apoia os teus</h2><p class="meta">Comprar um disco ou uma t-shirt é a forma mais direta de ajudar quem faz a música.</p><div class="tu-apoios">${apoia.map(a => { const v = U.A[a]; const u = v.bc ? (/^https?:/.test(v.bc) ? v.bc : `https://${v.bc}.bandcamp.com/`) : v.loja || v.pat; return `<a href="${e(u)}" target="_blank" rel="noopener"><span class="ft">${U.retrato(a)}</span><b>${e(v.n)}</b><span>${v.bc ? "Bandcamp" : v.loja ? "Loja" : "Apoio mensal"}</span></a>`; }).join("")}</div></section>` : ""}
    ${gostosHTML}
    <section class="tu-sec"><h2>Quem segues</h2><div class="grelha">${lista.map(a => U.cartao(a, `${U.proximas(a).length || "Sem"} ${U.proximas(a).length === 1 ? "concerto" : "concertos"}`)).join("")}</div></section>
    ${diarioHTML()}</div>`;
  json("recado.php?a=" + lista.slice(0, 300).map(encodeURIComponent).join(",")).then(rr => {
    const l = Object.entries(rr).flatMap(([a, xs]) => xs.map(x => [a, x])).filter(([, x]) => !x.z || !U.st.local?.dist || x.z === U.st.local.dist).sort((x, y) => y[1].d.localeCompare(x[1].d)).slice(0, 8);
    const s = $("tu-recs"); if (!s || !l.length) return; s.hidden = false; s.querySelector("div").innerHTML = l.map(([a, x]) => `<a class="tu-reclink" href="#a-${e(a)}">${recadoHTML(a, x, false)}</a>`).join("");
  });
  porque(lista);
}
function porque(lista) {
  prepara().then(g => {
    const s = $("tu-porque"); if (!s || !g.a) return;
    const zona = U.st.local?.dist || "", ja = new Set(lista), out = [], usados = new Set();
    for (const f of lista.slice().sort(() => Math.random() - 0.5)) {
      const gf = g.a[f]; if (!gf) continue;
      const cand = Object.keys(U.A).filter(a => !ja.has(a) && !usados.has(a) && g.a[a] === gf && U.proximas(a).length)
        .sort((x, y) => (zona ? (U.proximas(y).some(p => p.s.dist === zona) - U.proximas(x).some(p => p.s.dist === zona)) : 0) || (ORD[y]?.[0] || 0) - (ORD[x]?.[0] || 0));
      for (const a of cand.slice(0, 2)) { usados.add(a); out.push([a, f]); }
      if (out.length >= 10) break;
    }
    if (!out.length) return;
    s.hidden = false; s.querySelector(".fila").innerHTML = out.map(([a, f]) => { const p = U.proximas(a)[0]; return U.cartao(a, `Porque segues ${U.A[f].n}${p ? " · " + nomeDia(p.d) : ""}`); }).join("");
  });
}
function diarioHTML() {
  const l = Object.values(diario).sort((x, y) => y.d.localeCompare(x.d));
  if (!l.length) return `<section class="tu-sec"><h2>O teu diário de concertos</h2><p class="meta">Carrega em «Vou» num concerto. Depois do dia perguntamos se estiveste lá e guardamos aqui: quantos concertos viste, de quem e quantos quilómetros fizeste.</p></section>`;
  const arts = {}, salas = new Set(); for (const x of l) { for (const a of x.ar || []) arts[a] = (arts[a] || 0) + 1; salas.add(x.s + "|" + x.t); }
  const cron = l.slice().reverse().filter(x => x.lat); let km = 0; for (let i = 1; i < cron.length; i++) km += U.hv([cron[i - 1].lat, cron[i - 1].lon], [cron[i].lat, cron[i].lon]);
  const top = Object.entries(arts).sort((x, y) => y[1] - x[1]).slice(0, 3).filter(([a]) => U.A[a]);
  const ano = String(new Date().getFullYear()), esteAno = l.filter(x => x.d.startsWith(ano)).length;
  return `<section class="tu-sec tu-diario"><h2>O teu diário de concertos</h2>
    <div class="tu-nums"><div><b>${l.length}</b><span>${l.length === 1 ? "concerto" : "concertos"}</span></div><div><b>${esteAno}</b><span>em ${ano}</span></div><div><b>${salas.size}</b><span>${salas.size === 1 ? "sala" : "salas"}</span></div>${km >= 1 ? `<div><b>${Math.round(km).toLocaleString("pt-PT")}</b><span>km</span></div>` : ""}</div>
    ${top.length ? `<p class="meta">Quem mais viste: ${top.map(([a, n]) => `<a href="#a-${e(a)}">${e(U.A[a].n)}</a> (${n})`).join(", ")}</p>` : ""}
    ${l.slice(0, 50).map(x => `<div class="tu-mini"><b>${e(nomeDia(x.d))} ${x.d.slice(0, 4)}</b> ${e(x.n)} · ${e(x.s)}${x.t && x.t !== x.s ? ", " + e(x.t) : ""} <button class="ic" data-tirar="${e(x.id + "|" + x.d)}" aria-label="Tirar do diário">×</button></div>`).join("")}</section>`;
}

/* ---------- página inicial: os teus músicos por cima dos géneros ---------- */
function inicial(n = 0) {
  const g = $("v-generos"); if (!g) return;
  g.querySelector("#tu-ini")?.remove();
  const lista = U.seg.filter(a => U.A[a]); if (!lista.length) return;
  const ini = g.querySelector(".ini"); if (!ini) { if (n < 40) setTimeout(() => inicial(n + 1), 150); return; }
  const l = lista.map(a => [a, U.proximas(a)[0]]).sort((x, y) => (x[1]?.d || "9").localeCompare(y[1]?.d || "9")).slice(0, 10);
  const vistos = new Set(U.le("vistos-meus", [])), novos = new Set(lista.flatMap(U.proximas).filter(x => !vistos.has(x.c.id)).map(x => x.c.id)).size;
  const vaiA = Object.values(vou).filter(x => x.d >= hoje()).sort((x, y) => x.d.localeCompare(y.d))[0];
  ini.insertAdjacentHTML("beforebegin", `<section class="bloco tu-ini" id="tu-ini"><div class="bloco-cab"><div><h2>Os teus músicos</h2>${novos || vaiA ? `<p>${novos ? `<a href="#seguidos">${plural(novos, "concerto novo", "concertos novos")}</a>` : ""}${novos && vaiA ? " · " : ""}${vaiA ? `Vais a ${e(vaiA.n)}, ${e(nomeDia(vaiA.d))}` : ""}</p>` : ""}</div><a href="#seguidos">Tudo<svg><use href="#i-seta"/></svg></a></div>
    <div class="fila retratos">${l.map(([a, p]) => U.cartao(a, p ? `${U.rotuloDia(p.d)} · ${p.s.c || p.s.n}` : "Sem datas marcadas")).join("")}</div></section>`);
}

/* ---------- ligações ---------- */
document.addEventListener("click", ev => {
  const t = ev.target.closest("[data-tu]"); if (t) { encher(t.dataset.tu === "encher-o" ? "o" : "g"); return; }
  const s = ev.target.closest("[data-sim]"), n = ev.target.closest("[data-nao]"), x = ev.target.closest("[data-tirar]");
  if (s) { const k = s.dataset.sim, v = Object.values(vou).find(y => y.id + "|" + y.d === k); if (v) { marcarEstive(v, true); delete vou[v.id]; gVou(); U.aviso("Guardado no teu diário"); } seguidos(); }
  if (n) { nao[n.dataset.nao] = 1; U.guarda("nao-estive", nao); const id = n.dataset.nao.split("|")[0]; delete vou[id]; gVou(); seguidos(); }
  if (x) { delete diario[x.dataset.tirar]; gDiario(); seguidos(); }
  if (ev.target.closest("[data-gostos=esquecer]")) { U.guarda("gostos", []); U.aviso("Gostos esquecidos"); seguidos(); }
});
window.Tu = {
  vista(v, h) {
    if (v === "seguidos") seguidos();
    else if (v === "evento") evento(h.slice(2));
    else if (v === "artista") artista(h.slice(2));
    else if (v === "generos") inicial();
  }
};
// se app.js já desenhou a página antes de este ficheiro carregar
if (U.C.length) { const h = location.hash.slice(1).split("?")[0]; window.Tu.vista(h === "seguidos" ? "seguidos" : h.startsWith("e-") ? "evento" : h.startsWith("a-") ? "artista" : !h || h === "inicio" ? "generos" : "", h); }
}
