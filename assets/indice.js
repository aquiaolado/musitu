/* Musitu — página inicial: os géneros em letras grandes (maiores quanto mais músicos têm).
   Ao tocar num género, os seus músicos aparecem em colunas por baixo, os mais conhecidos primeiro.
   Lê data/artistas.json e data/generos.json: os músicos novos entram sozinhos.
   Uso: Indice.desenhar(elemento, artistas, generos, comConcertos, ligacao) */
(function () {
  const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"}[c]));
  const fmt = n => n.toLocaleString("pt-PT");
  const peso = (a, v) => (a.wp ? 3 : 0) + (a.img ? 2 : 0) + (v ? 3 : 0) + ["web", "sp", "ig", "fb", "yt", "bc"].filter(k => a[k]).length * .4 - (a.fim ? 1 : 0);
  function desenhar(caixa, A, G, vivos = new Set(), liga = s => "/" + s) {
    const fam = G.f || {}, gen = {};
    for (const [s, g] of Object.entries(G.a || {})) if (A[s] && fam[g]) (gen[g] ||= []).push(s);
    for (const l of Object.values(gen)) l.sort((x, y) => peso(A[y], vivos.has(y)) - peso(A[x], vivos.has(x)) || A[x].n.localeCompare(A[y].n, "pt"));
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
      const l = gen[g];
      caixaN.innerHTML = `<h2>${esc(fam[g])} <span>${fmt(l.length)}</span></h2><div class="ind-col">${l.slice(0, lim).map(s => `<a href="${liga(s)}">${esc(A[s].n)}</a>`).join("")}</div>
        ${l.length > lim ? `<button class="ind-mais">Ver mais ${fmt(l.length - lim)}</button>` : ""}`;
      caixaN.querySelector(".ind-mais")?.addEventListener("click", () => { lim += 240; abre(g); });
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
  window.Indice = {desenhar};
})();
