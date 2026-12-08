/* Musitu — página dos géneros: um círculo por género, do tamanho do número de músicos.
   Dentro de cada círculo, um ponto por músico; ao tocar no círculo, aproxima-se e aparecem os nomes.
   Lê data/artistas.json e data/generos.json: os músicos novos entram sozinhos.
   Precisa de d3-hierarchy (d3.pack). Uso: Generos.desenhar(elemento, artistas, generos, comConcertos) */
(function () {
  const NS = "http://www.w3.org/2000/svg";
  const SEM = "_sem";
  const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"}[c]));
  const el = (t, a = {}) => { const e = document.createElementNS(NS, t); for (const k in a) e.setAttribute(k, a[k]); return e; };
  const fmt = n => n.toLocaleString("pt-PT");
  const hash = t => [...String(t)].reduce((a, c) => a * 31 + c.charCodeAt(0) >>> 0, 7);

  /* importância de cada músico: só serve para o tamanho do ponto e a ordem dos nomes */
  function peso(a, vivo) {
    let p = 1;
    if (a.wp) p += 3; if (a.img) p += 2; if (vivo) p += 3;
    for (const k of ["web", "sp", "ig", "fb", "yt", "bc"]) if (a[k]) p += .4;
    if (a.fim) p *= .7;
    return p;
  }

  function desenhar(caixa, A, G, vivos = new Set(), liga = s => "/" + s) {
    const fam = G.f || {}, por = G.a || {};
    const grupos = {};
    for (const [s, a] of Object.entries(A)) {
      const g = fam[por[s]] ? por[s] : SEM;
      (grupos[g] ||= []).push({s, n: a.n, v: peso(a, vivos.has(s))});
    }
    const total = Object.values(grupos).reduce((t, l) => t + l.length, 0);
    const comGen = total - (grupos[SEM]?.length || 0);
    const nomeG = g => g === SEM ? "Ainda sem género" : fam[g];

    caixa.innerHTML = `<div class="gen-cab"><h1><span>${fmt(total)}</span> músicos portugueses</h1>
      <p>${Object.keys(grupos).filter(g => g !== SEM).length} géneros. Toca num círculo para veres quem lá está.</p></div>
      <div class="gen-palco"><button class="gen-volta" hidden aria-label="Voltar a todos os géneros">← Todos os géneros</button><h2 class="gen-qual" hidden></h2></div>
      <p class="gen-pe">Os géneros vêm da Wikidata e da MusicBrainz.${grupos[SEM] ? ` Há mais ${fmt(grupos[SEM].length)} músicos ainda sem género: <a href="${liga("x")[0] === "#" ? "#artistas" : "/#artistas"}">ver todos os músicos</a>.` : ""}</p>`;
    const palco = caixa.querySelector(".gen-palco"), volta = caixa.querySelector(".gen-volta"), qual = caixa.querySelector(".gen-qual");

    /* o círculo de cada músico conta pela raiz do peso, para os grandes não esmagarem os outros */
    const raiz = d3.hierarchy({filhos: Object.entries(grupos).filter(([g]) => g !== SEM).map(([g, l]) => ({g, filhos: l}))}, d => d.filhos)
      .sum(d => d.filhos ? 0 : Math.sqrt(d.v))
      .sort((a, b) => b.value - a.value);
    const L = 1000;
    d3.pack().size([L, L]).padding(d => d.depth === 0 ? 14 : 1.2)(raiz);

    const svg = el("svg", {viewBox: `0 0 ${L} ${L}`, class: "gen-svg", role: "img", "aria-label": "Géneros musicais em Portugal, em círculos"});
    const gG = el("g"), gP = el("g", {class: "gen-pontos"}), gN = el("g", {class: "gen-nomes"}), gT = el("g", {class: "gen-titulos"});
    svg.append(gG, gP, gN, gT);
    palco.append(svg);

    const generos = raiz.children;
    for (const g of generos) {
      const sem = g.data.g === SEM;
      const c = el("circle", {cx: g.x, cy: g.y, r: g.r, class: "gen-c" + (sem ? " sem" : ""), tabindex: 0, role: "button", "aria-label": `${nomeG(g.data.g)}: ${fmt(g.children.length)} músicos`});
      c.__g = g; gG.append(c);
      for (const m of g.children) {
        const p = el("circle", {cx: m.x, cy: m.y, r: Math.max(m.r - .3, .4), class: "gen-p"});
        gP.append(p);
      }
      /* título do género, ao centro */
      const t = el("text", {x: g.x, y: g.y, class: "gen-t" + (sem ? " sem" : "")});
      const a1 = el("tspan", {x: g.x, dy: "-.1em"}); a1.textContent = nomeG(g.data.g);
      const a2 = el("tspan", {x: g.x, dy: "1.15em", class: "gen-n"}); a2.textContent = fmt(g.children.length);
      t.append(a1, a2); t.__g = g; gT.append(t);
    }

    /* tamanho dos títulos em píxeis do ecrã: legíveis no telemóvel; se não cabem no círculo, ficam só no toque */
    function titulos() {
      const k = palco.clientWidth / L;
      for (const t of gT.children) {
        const g = t.__g, rp = g.r * k, nome = nomeG(g.data.g);
        const px = Math.min(rp / 4.2, 40, 1.7 * rp / (nome.length * .47));
        t.setAttribute("font-size", Math.max(px, 10.5) / k);
        t.firstChild.textContent = px < 10.5 ? (nome.length > 6 ? nome.split(/[ ,]/)[0] : nome) : nome;
        t.classList.toggle("peq", px < 7);
      }
    }
    titulos(); addEventListener("resize", () => { titulos(); if (atual) { atual.__pags = null; nomes(atual); } });

    /* dentro de um género: os nomes enchem o círculo, linha a linha; os mais conhecidos em letra maior.
       Se não couberem todos, «Ver mais» mostra a página seguinte de nomes. */
    let atual = null, vb = [0, 0, L, L], anim = 0, pag = 0;
    const cv = document.createElement("canvas").getContext("2d");
    const mede = (t, px) => { cv.font = `600 ${px}px Archivo, system-ui, sans-serif`; return cv.measureText(t).width; };
    const mais = document.createElement("button"); mais.className = "gen-mais"; mais.hidden = true; palco.append(mais);
    function paginas(g) {
      if (g.__pags && g.__w === palco.clientWidth) return g.__pags;
      const W = palco.clientWidth, R = W / 2 * .94, base0 = W < 600 ? 12 : 13;
      const ms = g.children.map(m => m.data).sort((a, b) => b.v - a.v);
      const n = ms.length, big = W < 600 ? 1.55 : 1.9, mid = W < 600 ? 1.2 : 1.35;
      /* mistura grandes e pequenos de forma estável, para as linhas ficarem variadas */
      const ordem = ms.map((m, i) => [m, i < n * .04 ? big : i < n * .18 ? mid : 1]).sort((x, y) => ((hash(x[0].s) % 7) - (hash(y[0].s) % 7)) || y[1] - x[1]);
      const disp = yy => 2 * Math.sqrt(Math.max(0, R * R - yy * yy));
      function arrumar(base, umaSo) {
        const pags = []; let resto = ordem;
        while (resto.length) {
          const linhas = [], usados = new Set(); let topo = -R + base * 1.2;
          while (topo < R - base * 1.6) {
            const fila = []; let alt = 0, larg = 0;
            for (let i = 0; i < resto.length; i++) {
              if (usados.has(i)) continue;
              const [m, f] = resto[i], px = base * f, h = Math.max(alt, px), w = mede(m.n, px) + px * .9;
              const lim = Math.min(disp(topo), disp(topo + h * 1.2)) - base * 2;
              if (larg + w <= lim) { fila.push([m, px, w - px * .9]); usados.add(i); larg += w; alt = h; }
              if (lim - larg < base * 3) break;
            }
            if (fila.length) { const y = topo + alt * .95; linhas.push({y, fila, larg: larg - fila[fila.length - 1][1] * .9}); topo = y + alt * .5; }
            else topo += base;
          }
          if (!usados.size) break;
          pags.push(linhas); resto = resto.filter((_, i) => !usados.has(i));
          if (umaSo && resto.length) return null;
        }
        return pags;
      }
      /* se couberem todos, a letra cresce até encher o círculo */
      let pags = null;
      for (const k of [2.2, 1.9, 1.6, 1.4, 1.25, 1.1]) if ((pags = arrumar(base0 * k, true))) break;
      pags ||= arrumar(base0, false);
      g.__w = W; return (g.__pags = pags);
    }
    function nomes(g) {
      gN.replaceChildren(); mais.hidden = true;
      if (!g) return;
      const pags = paginas(g), linhas = pags[pag % pags.length] || [];
      const W = palco.clientWidth, u = (2 * g.r * 1.06) / W; // unidades do desenho por pixel
      for (const l of linhas) {
        let x = g.x - l.larg * u / 2;
        for (const [m, px, w] of l.fila) {
          const a = el("a", {href: liga(m.s), class: "gen-m"});
          const t = el("text", {x: x, y: g.y + l.y * u, "font-size": px * u});
          t.textContent = m.n; a.append(t); gN.append(a);
          x += (w + px * .9) * u;
        }
      }
      if (pags.length > 1) {
        const vistos = pags.slice(0, pag % pags.length + 1).reduce((t, p) => t + p.reduce((s, l) => s + l.fila.length, 0), 0);
        mais.textContent = vistos < g.children.length ? `Ver mais ${fmt(g.children.length - vistos)} →` : "Voltar ao princípio";
        mais.hidden = false;
      }
    }
    mais.onclick = () => { pag++; gN.style.opacity = 0; setTimeout(() => { nomes(atual); gN.style.opacity = 1; }, 180); };
    function irPara(alvo, g, geral) {
      cancelAnimationFrame(anim);
      const de = vb.slice(), t0 = performance.now(), dur = 650;
      const passo = now => {
        const k = Math.min(1, (now - t0) / dur), e = k < .5 ? 4 * k ** 3 : 1 - (-2 * k + 2) ** 3 / 2;
        vb = de.map((v, i) => v + (alvo[i] - v) * e);
        svg.setAttribute("viewBox", vb.join(" "));
        if (k < 1) anim = requestAnimationFrame(passo); else if (g) document.fonts.ready.then(() => atual === g && nomes(g));
      };
      anim = requestAnimationFrame(passo);
    }
    function entrar(g) {
      if (atual === g) return;
      atual = g; pag = 0; nomes(null);
      palco.classList.add("dentro"); volta.hidden = false; qual.hidden = false;
      qual.innerHTML = `${esc(nomeG(g.data.g))} <span>${fmt(g.children.length)}</span>`;
      for (const c of gG.children) c.classList.toggle("on", c.__g === g);
      for (const t of gT.children) t.classList.toggle("on", t.__g === g);
      const m = g.r * 1.06;
      irPara([g.x - m, g.y - m, 2 * m, 2 * m], g);
      history.replaceState(null, "", "#g-" + g.data.g.replace(/^_/, ""));
    }
    function sair() {
      if (!atual) return;
      atual = null; nomes(null);
      palco.classList.remove("dentro"); volta.hidden = true; qual.hidden = true;
      for (const c of gG.children) c.classList.remove("on");
      for (const t of gT.children) t.classList.remove("on");
      irPara([0, 0, L, L], null, true);
      history.replaceState(null, "", location.pathname + location.search);
    }
    gG.addEventListener("click", e => { const g = e.target.__g; if (g) atual === g ? null : entrar(g); });
    gT.addEventListener("click", e => { const t = e.target.closest("text"); if (t?.__g) entrar(t.__g); });
    gG.addEventListener("keydown", e => { if ((e.key === "Enter" || e.key === " ") && e.target.__g) { e.preventDefault(); entrar(e.target.__g); } });
    svg.addEventListener("click", e => { if (e.target === svg) sair(); });
    volta.onclick = sair;
    document.addEventListener("keydown", e => { if (e.key === "Escape") sair(); });
    const h = location.hash.match(/^#g-(.+)$/);
    if (h) { const g = generos.find(x => x.data.g.replace(/^_/, "") === h[1]); if (g) setTimeout(() => entrar(g), 200); }
  }

  window.Generos = {desenhar};
})();
