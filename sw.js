// Service worker de Acumulación de Refugio.
// Subí VERSION cuando cambien íconos o manifest: activate borra las cachés viejas.
const VERSION = 'refugio-v2';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(VERSION)
            .then((c) => c.addAll(['./', 'manifest.webmanifest', 'iconos/icono-192.png?v=1']))
            .catch(() => {})
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((claves) =>
            Promise.all(claves.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
    );
    self.clients.claim();
});

async function primeroRed(request, clave = request) {
    const cache = await caches.open(VERSION);
    try {
        const respuesta = await fetch(request);
        if (respuesta.ok) cache.put(clave, respuesta.clone());
        return respuesta;
    } catch (error) {
        const guardada = await cache.match(clave);
        if (guardada) return guardada;
        throw error;
    }
}

async function primeroCache(request) {
    const guardada = await caches.match(request);
    if (guardada) return guardada;
    const respuesta = await fetch(request);
    if (respuesta.ok) (await caches.open(VERSION)).put(request, respuesta.clone());
    return respuesta;
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    // La portada: siempre de la red; sin conexión, la última guardada.
    // Otras páginas (ajustes.php) van directo a la red y nunca se guardan.
    if (request.mode === 'navigate') {
        const raiz = new URL(self.registration.scope).pathname;
        if (url.pathname === raiz || url.pathname === raiz + 'index.php') {
            event.respondWith(primeroRed(request, './'));
        }
        return;
    }
    if (url.pathname.endsWith('/ajustes.php')) return;

    // CSS y JS llevan ?v=<fecha de modificación>: la URL cambia con el contenido.
    if (/\.(css|js)$/.test(url.pathname) && url.searchParams.has('v')) {
        event.respondWith(primeroCache(request));
        return;
    }

    // Todo lo demás (el estado del contador, íconos, manifest): red primero,
    // así sin conexión se ve el último total conocido.
    event.respondWith(primeroRed(request));
});
