/* Musitu — página inicial em rede: os géneros espalhados pelo ecrã, ligados por linhas
   mais grossas quanto mais músicos têm em comum. Cada músico é um ponto, perto do(s) seu(s) género(s).
   Ao tocar num género, os nomes dos seus músicos espalham-se à volta dele.
   Lê data/artistas.json e data/generos.json ("a": género principal, "m": outros géneros).
   Uso: Rede.desenhar(elemento, artistas, generos, comConcertos, ligacao) */
(function () {
  const NS = "http://www.w3.org/2000/svg";
  const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"}[c]));
  const el = (t, a = {}) => { const e = document.createElementNS(NS, t); for (const k in a) e.setAttribute(k, a[k]); return e; };
  const fmt = n => n.toLocaleString("pt-PT");
  const hash = t => [...String(t)].reduce((a, c) => a * 31 + c.charCodeAt(0) >>> 0, 7);
  const cv = document.createElement("canvas").getContext("2d");
  const mede = (t, px, w = 600) => { cv.font = `${w} ${px}px Archivo, system-ui, sans-serif`; return cv.measureText(t).width; };

  function peso(a, vivo) {
    let p = 1;
    if (a.wp) p += 3; if (a.img) p += 2; if (vivo) p += 3;
    for (const k of ["web", "sp", "ig", "fb", "yt", "bc"]) if (a[k]) p += .4;
    if (a.fim) p *= .7;
    return p;
  }

  function desenhar(caixa, A, G, vivos = new Set(), liga = s => "/" + s) {
    const fam = G.f || {}, prin = G.a || {}, outras = G.m || {};
    /* músicos com género */
    const mus = [];
    for (const [s, a] of Object.entries(A)) {
      if (!fam[prin[s]]) continue;
      mus.push({s, n: a.n, v: peso(a, vivos.has(s)), g: [prin[s], ...(outras[s] || []).filter(x => fam[x])]});
    }
    const total = Object.keys(A).length, sem = total - mus.length;
    /* géneros e ligações */
    const gen = {};
    for (const m of mus) for (const [i, g] of m.g.entries()) { const x = gen[g] ||= {id: g, nome: fam[g], prin: [], todos: []}; if (!i) x.prin.push(m); x.todos.push(m); }
    const nos = Object.values(gen).filter(g => g.prin.length).sort((a, b) => b.prin.length - a.prin.length);
    const idx = Object.fromEntries(nos.map((g, i) => [g.id, i]));
    const lig = {};
    for (const m of mus) for (let i = 0; i < m.g.length; i++) for (let j = i + 1; j < m.g.length; j++) {
      const a = idx[m.g[i]], b = idx[m.g[j]]; if (a == null || b == null) continue;
      const k = a < b ? a + "-" + b : b + "-" + a; lig[k] = (lig[k] || 0) + 1;
    }
    const arestas = Object.entries(lig).map(([k, w]) => { const [a, b] = k.split("-").map(Number); return {a, b, w}; });
    const maxW = Math.max(1, ...arestas.map(e => e.w));

    caixa.innerHTML = `<div class="rede-cab"><h1><span>${fmt(total)}</span> músicos portugueses</h1>
      <p>${nos.length} géneros, ligados pelos músicos que tocam em mais de um. Toca num género.</p></div>
      <div class="rede-palco"><button class="rede-volta" hidden>← Todos os géneros</button></div>
      <p class="rede-pe">Os géneros vêm da Wikidata e da MusicBrainz.${sem ? ` Há mais ${fmt(sem)} músicos ainda sem género: <a href="${liga("x")[0] === "#" ? "#artistas" : "/#artistas"}">ver todos os músicos</a>.` : ""}</p>`;
    const palco = caixa.querySelector(".rede-palco"), volta = caixa.querySelector(".rede-volta");
    const svg = el("svg", {class: "rede-svg", role: "img", "aria-label": "Rede dos géneros musicais em Portugal"});
    const gL = el("g", {class: "rede-lig"}), gP = el("g", {class: "rede-pts"}), gT = el("g", {class: "rede-tit"}), gN = el("g", {class: "rede-nomes"});
    svg.append(gL, gP, gT, gN); palco.append(svg);

    let W, H, R, sel = null;
    function disposicao() {
      W = palco.clientWidth; H = Math.max(W < 600 ? 640 : 560, Math.min(innerHeight - 90, W * .75));
      svg.setAttribute("viewBox", `0 0 ${W} ${H}`); svg.style.height = H + "px";
      /* raio de cada nuvem: a área total das nuvens ocupa cerca de um quinto do ecrã */
      const soma = nos.reduce((t, g) => t + g.prin.length, 0);
      const c = Math.sqrt(W * H * .2 / (Math.PI * soma));
      R = nos.map(g => Math.max(10, c * Math.sqrt(g.prin.length)));
      /* posições: começam sempre iguais e acomodam-se: molas nas ligações, repulsão entre todos,
         e nenhum género (nuvem ou nome) pisa outro */
      const k = W < 600 ? .75 : 1;
      const px = R.map(r => Math.max(11 / k, Math.min(34, 8 + r * .32)) * k);
      const hw = nos.map((g, i) => Math.max(R[i], mede(g.nome.toUpperCase(), px[i], 800) * .62 / 2 + 8) + 10);
      const hh = nos.map((g, i) => Math.max(R[i], px[i] * 1.1) + 12);
      const p = nos.map((g, i) => { const a = i * 2.39996, r = .42 * Math.sqrt((i + .5) / nos.length); return [W / 2 + Math.cos(a) * r * W, H / 2 + Math.sin(a) * r * H]; });
      const N = 900;
      for (let it = 0; it < N; it++) {
        const f = p.map(() => [0, 0]), t = 1 - it / N;
        for (let i = 0; i < p.length; i++) for (let j = i + 1; j < p.length; j++) {
          const dx = p[j][0] - p[i][0], dy = p[j][1] - p[i][1], d = Math.hypot(dx, dy) || .1;
          const rep = 2200 / d; // afastam-se sempre um pouco
          f[i][0] -= dx / d * rep; f[i][1] -= dy / d * rep; f[j][0] += dx / d * rep; f[j][1] += dy / d * rep;
          const ox = hw[i] + hw[j] - Math.abs(dx), oy = hh[i] + hh[j] - Math.abs(dy);
          if (ox > 0 && oy > 0) { // sobrepõem-se: empurrar pelo lado mais curto
            if (ox / (hw[i] + hw[j]) < oy / (hh[i] + hh[j])) { const s = Math.sign(dx) || 1; f[i][0] -= s * ox * 2; f[j][0] += s * ox * 2; }
            else { const s = Math.sign(dy) || 1; f[i][1] -= s * oy * 2; f[j][1] += s * oy * 2; }
          }
        }
        for (const e of arestas) {
          const i = e.a, j = e.b, dx = p[j][0] - p[i][0], dy = p[j][1] - p[i][1], d = Math.hypot(dx, dy) || .1;
          const wn = Math.sqrt(e.w / maxW), alvo = R[i] + R[j] + 30 + 140 * (1 - wn);
          const kk = (d - alvo) * .7 * wn;
          f[i][0] += dx / d * kk; f[i][1] += dy / d * kk; f[j][0] -= dx / d * kk; f[j][1] -= dy / d * kk;
        }
        for (let i = 0; i < p.length; i++) {
          f[i][0] += (W / 2 - p[i][0]) * .02; f[i][1] += (H / 2 - p[i][1]) * .035;
          p[i][0] += Math.max(-30, Math.min(30, f[i][0] * .5)) * (.2 + t); p[i][1] += Math.max(-30, Math.min(30, f[i][1] * .5)) * (.2 + t);
          p[i][0] = Math.max(hw[i] + 16, Math.min(W - hw[i] - 16, p[i][0])); p[i][1] = Math.max(hh[i] + 8, Math.min(H - hh[i] - 8, p[i][1]));
        }
      }
      /* por fim, só afastar o que ainda se pisa */
      for (let it = 0; it < 300; it++) {
        let mexeu = false;
        for (let i = 0; i < p.length; i++) for (let j = i + 1; j < p.length; j++) {
          const dx = p[j][0] - p[i][0], dy = p[j][1] - p[i][1];
          const ox = hw[i] + hw[j] - Math.abs(dx), oy = hh[i] + hh[j] - Math.abs(dy);
          if (ox > 0 && oy > 0) {
            mexeu = true;
            if (ox / (hw[i] + hw[j]) < oy / (hh[i] + hh[j])) { const s = (Math.sign(dx) || 1) * ox / 2 + .5; p[i][0] -= s; p[j][0] += s; }
            else { const s = (Math.sign(dy) || 1) * oy / 2 + .5; p[i][1] -= s; p[j][1] += s; }
          }
        }
        for (let i = 0; i < p.length; i++) { p[i][0] = Math.max(hw[i] + 16, Math.min(W - hw[i] - 16, p[i][0])); p[i][1] = Math.max(hh[i] + 8, Math.min(H - hh[i] - 8, p[i][1])); }
        if (!mexeu) break;
      }
      nos.forEach((g, i) => { g.x = p[i][0]; g.y = p[i][1]; g.r = R[i]; });
      /* pontos dos músicos: os de um só género em girassol à volta dele (os mais conhecidos ao centro);
         os de vários géneros ficam entre eles */
      for (const g of nos) {
        const l = g.prin.filter(m => m.g.length === 1).sort((a, b) => b.v - a.v);
        l.forEach((m, i) => { const a = i * 2.39996, r = g.r * Math.sqrt((i + .5) / Math.max(l.length, 1)); m.x = g.x + Math.cos(a) * r; m.y = g.y + Math.sin(a) * r; });
      }
      for (const m of mus) if (m.g.length > 1) {
        const ws = m.g.map((x, i) => gen[x]?.x != null ? (i ? .7 / (m.g.length - 1) : 1.3) : 0), s = ws.reduce((a, b) => a + b, 0);
        let x = 0, y = 0; m.g.forEach((g, i) => { if (ws[i]) { x += gen[g].x * ws[i]; y += gen[g].y * ws[i]; } }); x /= s; y /= s;
        const h = hash(m.s), a = (h % 360) * Math.PI / 180, r = 4 + (h >> 9) % 22;
        m.x = x + Math.cos(a) * r; m.y = y + Math.sin(a) * r;
      }
      pintar();
    }

    function pintar() {
      gL.replaceChildren(); gP.replaceChildren(); gT.replaceChildren(); gN.replaceChildren();
      for (const e of arestas) {
        if (e.w < 2) continue; // uma ligação de um só músico é ruído
        const a = nos[e.a], b = nos[e.b], wn = Math.sqrt(e.w / maxW);
        const ln = el("line", {x1: a.x, y1: a.y, x2: b.x, y2: b.y, "stroke-width": (.5 + 6 * wn).toFixed(2), style: `--o:${(.05 + .3 * wn).toFixed(2)}`, class: e.w < 5 ? "fraca" : ""});
        ln.__e = e; gL.append(ln);
      }
      for (const m of mus) {
        const c = el("circle", {cx: m.x.toFixed(1), cy: m.y.toFixed(1), r: (1.3 + Math.min(m.v, 9) * .22).toFixed(2)});
        c.__m = m; gP.append(c);
      }
      const k = W < 600 ? .75 : 1;
      for (const g of nos) {
        const px = Math.max(11 / k, Math.min(34, 8 + g.r * .32)) * k;
        const t = el("text", {x: g.x, y: g.y, "font-size": px.toFixed(1), tabindex: 0, role: "button", "aria-label": `${g.nome}: ${fmt(g.prin.length)} músicos`});
        const a1 = el("tspan", {x: g.x, dy: "-.05em"}); a1.textContent = g.nome;
        const a2 = el("tspan", {x: g.x, dy: "1.1em", class: "rede-n"}); a2.textContent = fmt(g.todos.length);
        t.append(a1, a2); t.__g = g; gT.append(t);
      }
      if (sel) escolher(sel, true);
    }

    /* nomes de um género, espalhados à volta dele sem se tocarem */
    function nomes(g) {
      gN.replaceChildren();
      const base = W < 600 ? 11.5 : 13, caixas = [];
      for (const t of gT.children) { const b = t.getBBox(), m = t.__g === g ? 8 : 2; caixas.push([b.x - m, b.y - m, b.x + b.width + m, b.y + b.height + m]); }
      const livre = b => b[0] > 4 && b[2] < W - 4 && b[1] > 4 && b[3] < H - 4 && !caixas.some(c => b[0] < c[2] && b[2] > c[0] && b[1] < c[3] && b[3] > c[1]);
      const l = g.todos.slice().sort((a, b) => b.v - a.v), n = l.length;
      let postos = 0;
      l.forEach((m, i) => {
        const px = i < n * .05 ? base * 1.7 : i < n * .2 ? base * 1.3 : base;
        const w = mede(m.n, px), h = px * 1.15;
        const x0 = m.g.length > 1 ? m.x : g.x, y0 = m.g.length > 1 ? m.y : g.y;
        for (let s = 0; s < 1400; s++) { // espiral a partir do sítio do músico
          const a = s * .35, r = 3 * Math.sqrt(s) * 6;
          const cx = x0 + Math.cos(a) * r * 1.3, cy = y0 + Math.sin(a) * r * .8;
          const b = [cx - w / 2 - 3, cy - h / 2, cx + w / 2 + 3, cy + h / 2];
          if (livre(b)) {
            caixas.push(b); postos++;
            const ln = el("a", {href: liga(m.s), class: "rede-m"});
            const t = el("text", {x: cx.toFixed(1), y: (cy + px * .35).toFixed(1), "font-size": px.toFixed(1)}); t.textContent = m.n;
            ln.append(t); gN.append(ln); return;
          }
        }
      });
      if (postos < n) {
        const t = el("text", {x: W / 2, y: H - 10, class: "rede-resto"}); t.textContent = `e mais ${fmt(n - postos)} que não couberam no ecrã`;
        gN.append(t);
      }
    }

    function escolher(g, so) {
      sel = g; palco.classList.add("dentro"); volta.hidden = false;
      const viz = new Set([g]);
      for (const ln of gL.children) { const e = ln.__e, on = nos[e.a] === g || nos[e.b] === g; ln.classList.toggle("on", on); if (on) { viz.add(nos[e.a]); viz.add(nos[e.b]); } }
      for (const c of gP.children) c.classList.toggle("on", c.__m.g.includes(g.id));
      for (const t of gT.children) { t.classList.toggle("on", t.__g === g); t.classList.toggle("viz", viz.has(t.__g) && t.__g !== g); }
      nomes(g);
      if (!so) history.replaceState(null, "", "#g-" + g.id);
    }
    function largar() {
      if (!sel) return; sel = null; palco.classList.remove("dentro"); volta.hidden = true; gN.replaceChildren();
      for (const x of [...gL.children, ...gP.children, ...gT.children]) x.classList.remove("on", "viz");
      history.replaceState(null, "", location.pathname + location.search);
    }
    const alvo = e => { const t = e.target.closest("text"); return t?.__g || null; };
    gT.addEventListener("click", e => { const g = alvo(e); if (g) g === sel ? largar() : escolher(g); });
    gT.addEventListener("keydown", e => { const g = alvo(e); if (g && (e.key === "Enter" || e.key === " ")) { e.preventDefault(); escolher(g); } });
    /* tocar numa nuvem também escolhe o género mais próximo */
    svg.addEventListener("click", e => {
      if (e.target.closest("a, text")) return;
      const r = svg.getBoundingClientRect(), x = (e.clientX - r.left) * W / r.width, y = (e.clientY - r.top) * H / r.height;
      const g = nos.find(g => Math.hypot(g.x - x, g.y - y) < g.r + 8);
      if (g && g !== sel) escolher(g); else largar();
    });
    volta.onclick = largar;
    document.addEventListener("keydown", e => { if (e.key === "Escape") largar(); });
    /* desenha quando o palco tiver largura (separador escondido ou janela minimizada têm largura 0) e redesenha se mudar */
    let rt, pronto = false;
    new ResizeObserver(() => { clearTimeout(rt); rt = setTimeout(() => { const w = palco.clientWidth; if (pronto && w > 50 && Math.abs(w - (W || 0)) > 30) disposicao(); }, 200); }).observe(palco);
    (document.fonts?.ready || Promise.resolve()).then(() => {
      pronto = true; if (palco.clientWidth <= 50) return;
      disposicao();
      const h = location.hash.match(/^#g-(.+)$/); if (h && gen[h[1]]?.x != null) escolher(gen[h[1]], true);
    });
    // vindo de uma página de músico («Ver todos em…») com a rede já desenhada
    addEventListener("hashchange", () => { const h = location.hash.match(/^#g-(.+)$/); if (h && gen[h[1]]?.x != null && gen[h[1]] !== sel) escolher(gen[h[1]], true); });
  }

  window.Rede = {desenhar};
})();
