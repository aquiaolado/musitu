// Musitu como aplicação: abre mesmo sem rede com a última agenda vista, e mostra as notificações dos músicos seguidos.
const CACHE = "musitu-v3";
self.addEventListener("install", e => { self.skipWaiting(); e.waitUntil(caches.open(CACHE).then(c => c.addAll(["/", "/assets/app.css", "/assets/indice.css", "/assets/app.js", "/favicon.svg", "/icone-192.png"]).catch(() => {}))); });
self.addEventListener("activate", e => e.waitUntil(caches.keys().then(k => Promise.all(k.filter(x => x !== CACHE).map(x => caches.delete(x)))).then(() => self.clients.claim())));
self.addEventListener("fetch", e => {
  const u = new URL(e.request.url);
  if (e.request.method !== "GET" || u.origin !== location.origin || u.pathname.endsWith(".php") && !u.pathname.endsWith("edicoes.php")) return;
  // primeiro a rede (dados sempre frescos); sem rede, a última cópia guardada
  e.respondWith(fetch(e.request).then(r => { if (r.ok) { const c = r.clone(); caches.open(CACHE).then(x => x.put(e.request, c)); } return r; })
    .catch(() => caches.match(e.request, {ignoreSearch: true}).then(r => r || caches.match("/"))));
});

/* notificações: o servidor só acorda o aparelho (mensagem vazia); o texto vem de push.php */
const pedir = corpo => fetch("/push.php", {method: "POST", headers: {"Content-Type": "application/json"}, body: JSON.stringify(corpo)}).then(r => r.json());
self.addEventListener("push", e => e.waitUntil((async () => {
  let l = [];
  try { const s = await self.registration.pushManager.getSubscription(); if (s) l = (await pedir({acao: "ver", e: s.endpoint})).p || []; } catch (x) {}
  if (!l.length) l = [{t: "Musitu", b: "Há concertos novos dos músicos que segues.", u: "/#seguidos"}];
  // muitos de uma vez: uma só notificação
  if (l.length > 3) l = [{t: `Concertos novos de ${l.length} músicos`, b: l.map(x => x.t).slice(0, 5).join(", ") + (l.length > 5 ? "…" : ""), u: "/#seguidos"}];
  await Promise.all(l.map(x => self.registration.showNotification(x.t, {body: x.b, icon: "/icone-192.png", badge: "/icone-badge.png", tag: x.u, data: {u: x.u}, lang: "pt-PT"})));
})()));
self.addEventListener("notificationclick", e => {
  e.notification.close();
  const u = new URL(e.notification.data?.u || "/", location.origin).href;
  e.waitUntil(clients.matchAll({type: "window", includeUncontrolled: true}).then(ws => {
    const w = ws.find(x => new URL(x.url).origin === location.origin);
    return w ? w.focus().then(() => w.navigate(u)).catch(() => clients.openWindow(u)) : clients.openWindow(u);
  }));
});
self.addEventListener("pushsubscriptionchange", e => e.waitUntil((async () => {
  const velho = e.oldSubscription?.endpoint; if (!velho) return;
  const novo = e.newSubscription || await self.registration.pushManager.subscribe(e.oldSubscription.options);
  await pedir({acao: "trocar", e: velho, sub: novo.toJSON()});
})()));
