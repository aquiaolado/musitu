/* Musitu — página inicial: os géneros em letras grandes (maiores quanto mais músicos têm).
   Ao tocar num género, os seus músicos aparecem em colunas por baixo, os mais conhecidos primeiro.
   Lê data/artistas.json e data/generos.json: os músicos novos entram sozinhos.
   Ordem: data/ordem.json (scripts/ordem.py) = {slug: [notoriedade, concertos, km, ano, tipo]}.
   Uso: Indice.desenhar(elemento, artistas, generos, comConcertos, ligacao, ordem)
        Indice.ordenar(slugs, modo, artistas, ordem) e Indice.botoes(modo): as mesmas ordens na lista de músicos. */
(function () {
  const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"}[c]));
  const fmt = n => n.toLocaleString("pt-PT");
  const MODOS = [["con", "Mais conhecidos"], ["conc", "Mais concertos"], ["km", "Mais quilómetros"], ["ant", "Mais antigos"], ["az", "A–Z"]];
  const IDX = {conc: 1, km: 2, ant: 3};
  const chaveAZ = n => { const c = String(n).normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9 ]/g, "").trim(); return /^[a-z]/.test(c) ? c : "~" + c; };
  // devolve só os que têm o valor (concertos, km, ano); «con» e «az» devolvem todos
  function ordenar(l, modo, A, O = {}) {
    const nt = s => O[s] ? O[s][0] : peso(A[s], false), por = (x, y) => nt(y) - nt(x) || A[x].n.localeCompare(A[y].n, "pt");
    if (modo === "az") { const k = {}; for (const s of l) k[s] = chaveAZ(A[s].n); return [...l].sort((x, y) => k[x] < k[y] ? -1 : k[x] > k[y] ? 1 : 0); }
    const i = IDX[modo]; if (!i) return [...l].sort(por);
    const v = s => O[s]?.[i] || 0, r = l.filter(modo === "ant" ? s => v(s) >= (O[s][4] === "n" ? 1926 : 1900) && !A[s].fim : v);  // «mais antigos»: ainda no ativo
    return r.sort(modo === "ant" ? (x, y) => v(x) - v(y) || por(x, y) : (x, y) => v(y) - v(x) || por(x, y));
  }
  // o número que justifica a ordem, discreto ao lado do nome
  const valor = (s, modo, O) => { const x = O[s]; if (!x || !IDX[modo]) return ""; return ` <small>${modo === "ant" ? x[3] : fmt(x[IDX[modo]]) + (modo === "km" ? " km" : "")}</small>`; };
  const botoes = modo => `<nav class="ordem" aria-label="Ordenar">${MODOS.map(([k, t]) => `<button type="button" data-ordem="${k}"${k === modo ? ' aria-pressed="true"' : ""}>${t}</button>`).join("")}</nav>`;
  const peso = (a, v) => (a.wp ? 3 : 0) + (a.img ? 2 : 0) + (v ? 3 : 0) + ["web", "sp", "ig", "fb", "yt", "bc"].filter(k => a[k]).length * .4 - (a.fim ? 1 : 0);
  function desenhar(caixa, A, G, vivos = new Set(), liga = s => "/" + s, O = {}) {
    const fam = G.f || {}, gen = {};
    let modo = "con";
    for (const [s, g] of Object.entries(G.a || {})) if (A[s] && fam[g]) (gen[g] ||= []).push(s);
    const nt = s => O[s] ? O[s][0] : peso(A[s], vivos.has(s));
    for (const l of Object.values(gen)) l.sort((x, y) => nt(y) - nt(x) || A[x].n.localeCompare(A[y].n, "pt"));
    const lista = Object.entries(gen).sort((a, b) => b[1].length - a[1].length);
    const total = Object.keys(A).length, max = lista.length ? lista[0][1].length : 1, sem = total - lista.reduce((t, [, l]) => t + l.length, 0);
    caixa.innerHTML = `<div class="ind"><h1><span>${fmt(total)}</span> músicos portugueses</h1><p class="ind-sub">Escolhe um género.</p>
      <div class="ind-gen">${lista.map(([g, l]) => { const k = Math.sqrt(l.length / max);
        return `<a href="#g-${g}" data-g="${g}" style="font-size:min(${(17 + 31 * k).toFixed(0)}px,${(3.4 + 4 * k).toFixed(1)}vw + 4px)">${esc(fam[g])}<sup>${fmt(l.length)}</sup></a>`; }).join(" ")}</div>
      <div class="ind-nomes" aria-live="polite"></div>
      <p class="ind-pe">Os géneros vêm da Wikidata, da MusicBrainz e do Discogs.${sem > 0 ? ` Há mais ${fmt(sem)} músicos ainda sem género: <a href="#artistas">ver todos os músicos</a>.` : ""}</p></div>`;
    const caixaN = caixa.querySelector(".ind-nomes");
    let lim = 120;
    function abre(g, rolar) {
      for (const a of caixa.querySelectorAll(".ind-gen a")) a.classList.toggle("on", a.dataset.g === g);
      if (!gen[g]) { caixaN.innerHTML = ""; return; }
      const l = modo === "con" ? gen[g] : ordenar(gen[g], modo, A, O);
      caixaN.innerHTML = `<h2>${esc(fam[g])} <span>${fmt(gen[g].length)}</span></h2>${Object.keys(O).length ? botoes(modo) : ""}<div class="ind-col">${l.slice(0, lim).map(s => `<a href="${liga(s)}">${esc(A[s].n)}${valor(s, modo, O)}</a>`).join("")}</div>
        ${l.length ? "" : `<p class="ind-vazio">Ainda nenhum com este dado.</p>`}${l.length > lim ? `<button class="ind-mais">Ver mais ${fmt(l.length - lim)}</button>` : ""}`;
      caixaN.querySelector(".ind-mais")?.addEventListener("click", () => { lim += 240; abre(g); });
      for (const b of caixaN.querySelectorAll("[data-ordem]")) b.addEventListener("click", () => { modo = b.dataset.ordem; lim = 120; abre(g); });
      if (rolar) caixaN.scrollIntoView({behavior: "smooth", block: "start"});
    }
    caixa.addEventListener("click", e => {
      const a = e.target.closest("[data-g]"); if (!a) return;
      e.preventDefault(); lim = 120; abre(a.dataset.g, true); history.replaceState(null, "", "#g-" + a.dataset.g);
    });
    const h = location.hash.match(/^#g-(.+)$/); if (h) abre(h[1]);
    // vindo de uma página de músico («Ver todos em…») com a página já desenhada
    addEventListener("hashchange", () => { const h = location.hash.match(/^#g-(.+)$/); if (h && gen[h[1]]) { lim = 120; setTimeout(() => abre(h[1], true), 60); } });
  }
  window.Indice = {desenhar, ordenar, botoes};
})();
