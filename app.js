(() => {
    'use strict';

    const CONFIG = window.CONFIG || { meta: 100000, maxPorOfrenda: 50000 };
    const CUENTAS_MALA = 108;
    const CIRCUNFERENCIA = 2 * Math.PI * 96;
    const COLORES = ['#a896d8', '#eea0b8', '#f2ab90', '#8fc4a6', '#9fbfe3', '#d6b06a', '#c49ad6'];
    const PETALOS = ['#f6c6d4', '#e7dffb', '#fbd9c8', '#d8c8f2', '#fde2d6', '#f4b6c8'];
    const movimientoReducido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const $ = (sel) => document.querySelector(sel);
    const numero = new Intl.NumberFormat('es-AR');
    const relativo = new Intl.RelativeTimeFormat('es', { numeric: 'auto' });

    // ---------- Almacenamiento local (puede no estar disponible) ----------
    const memoria = {};
    const almacen = {
        leer(clave) {
            try { return localStorage.getItem(clave); } catch { return memoria[clave] ?? null; }
        },
        guardar(clave, valor) {
            try { localStorage.setItem(clave, valor); } catch { memoria[clave] = valor; }
        },
    };

    function obtenerDispositivo() {
        let token = almacen.leer('mantras.dispositivo');
        if (!token || !/^[a-f0-9]{64}$/.test(token)) {
            const bytes = new Uint8Array(32);
            crypto.getRandomValues(bytes);
            token = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
            almacen.guardar('mantras.dispositivo', token);
        }
        return token;
    }
    const DISPOSITIVO = obtenerDispositivo();

    // Nombre o usuario privado: queda en este dispositivo y viaja solo en una cabecera.
    // El servidor guarda una huella, nunca el nombre, y no lo muestra en ningún lado.
    // Con la estadística personal apagada (Ajustes) no se manda ningún nombre.
    let usuario = CONFIG.personal ? (almacen.leer('mantras.nombre') || '').trim() : '';

    // ---------- API ----------
    async function api(cuerpo) {
        let respuesta;
        try {
            respuesta = await fetch('api.php', {
                method: cuerpo ? 'POST' : 'GET',
                cache: 'no-store',
                headers: {
                    'X-Dispositivo': DISPOSITIVO,
                    ...(usuario ? { 'X-Usuario': encodeURIComponent(usuario) } : {}),
                    ...(cuerpo ? { 'Content-Type': 'application/json' } : {}),
                },
                body: cuerpo ? JSON.stringify(cuerpo) : undefined,
            });
        } catch {
            throw new Error('No hay conexión con el servidor. Revisá tu internet.');
        }
        let datos;
        try { datos = await respuesta.json(); } catch { throw new Error('El servidor respondió algo inesperado.'); }
        if (!respuesta.ok) throw new Error(datos.error || 'Algo salió mal. Probá de nuevo.');
        return datos;
    }

    // ---------- Aviso ----------
    const aviso = $('#aviso');
    let temporizadorAviso;
    function avisar(texto, esError = false) {
        aviso.textContent = texto;
        aviso.classList.toggle('error', esError);
        aviso.classList.add('visible');
        clearTimeout(temporizadorAviso);
        temporizadorAviso = setTimeout(() => aviso.classList.remove('visible'), esError ? 5000 : 3800);
    }

    // ---------- Números animados ----------
    const mostrados = new Map();
    function animarNumero(el, hasta) {
        const desde = mostrados.get(el) ?? 0;
        mostrados.set(el, hasta);
        if (desde === hasta) { el.textContent = numero.format(hasta); return; }
        if (movimientoReducido) { el.textContent = numero.format(hasta); return; }
        const inicio = performance.now();
        const duracion = 1100;
        const paso = (t) => {
            const p = Math.min((t - inicio) / duracion, 1);
            const suave = 1 - Math.pow(1 - p, 4);
            el.textContent = numero.format(Math.round(desde + (hasta - desde) * suave));
            if (p < 1 && mostrados.get(el) === hasta) requestAnimationFrame(paso);
        };
        requestAnimationFrame(paso);
    }

    // ---------- Pintar estado ----------
    const anillo = $('#anillo-progreso');
    anillo.style.strokeDasharray = CIRCUNFERENCIA;
    anillo.style.strokeDashoffset = CIRCUNFERENCIA;

    function porcentaje(total, meta) {
        const p = (total / meta) * 100;
        if (p > 0 && p < 1) return p.toLocaleString('es-AR', { maximumFractionDigits: 1 });
        return Math.floor(p).toLocaleString('es-AR');
    }

    function hace(segundos) {
        if (segundos < 45) return 'recién';
        if (segundos < 3600) return relativo.format(-Math.round(segundos / 60), 'minute');
        if (segundos < 86400) return relativo.format(-Math.round(segundos / 3600), 'hour');
        if (segundos < 86400 * 30) return relativo.format(-Math.round(segundos / 86400), 'day');
        return new Date(Date.now() - segundos * 1000).toLocaleDateString('es-AR', { day: 'numeric', month: 'long' });
    }

    let idsMostrados = null;
    function pintarRecientes(recientes, ahora, resaltar) {
        const lista = $('#recientes');
        lista.replaceChildren();
        if (!recientes.length) {
            const li = document.createElement('li');
            li.className = 'vacio';
            li.textContent = 'Todavía no hay ofrendas. ¡Que la tuya sea la primera!';
            lista.append(li);
            idsMostrados = new Set();
            return;
        }
        for (const r of recientes) {
            const li = document.createElement('li');
            if (r.id === resaltar || (idsMostrados && !idsMostrados.has(r.id))) li.classList.add('nueva');
            if (r.propia) li.classList.add('propia');

            const avatar = document.createElement('span');
            avatar.className = 'avatar';
            avatar.textContent = '✿';
            avatar.style.setProperty('--c', COLORES[r.id % COLORES.length]);
            avatar.setAttribute('aria-hidden', 'true');

            const quien = document.createElement('div');
            quien.className = 'quien';
            const strong = document.createElement('strong');
            // "Tu ofrenda" solo lo ve quien la hizo, en su propio dispositivo.
            strong.textContent = r.propia ? 'Tu ofrenda' : 'Ofrenda anónima';
            const small = document.createElement('small');
            small.textContent = hace(Math.max(0, ahora - r.creado));
            quien.append(strong, small);
            if (r.deshacible) {
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.className = 'deshacer';
                boton.textContent = 'Deshacer';
                boton.addEventListener('click', () => deshacer(r));
                small.append(' · ');
                small.append(boton);
            }

            const cantidad = document.createElement('span');
            cantidad.className = 'cantidad';
            cantidad.textContent = '+' + numero.format(r.cantidad);

            li.append(avatar, quien, cantidad);
            lista.append(li);
        }
        idsMostrados = new Set(recientes.map((r) => r.id));
    }

    const diaSemana = new Intl.DateTimeFormat('es-AR', { weekday: 'long' });
    const diaMes = new Intl.DateTimeFormat('es-AR', { day: 'numeric', month: 'short' });
    function pintarPorDia(porDia) {
        const lista = $('#por-dia');
        if (!lista || !Array.isArray(porDia)) return;
        lista.replaceChildren();
        const maximo = Math.max(...porDia.map((d) => d.total));
        if (maximo === 0) {
            const li = document.createElement('li');
            li.className = 'vacio';
            li.textContent = 'Todavía no hay ofrendas esta semana.';
            lista.append(li);
            return;
        }
        porDia.forEach((d, i) => {
            // La fecha viene como texto en hora de Argentina: se arma por partes para
            // que el huso del dispositivo no la corra un día.
            const [a, m, dd] = d.fecha.split('-').map(Number);
            const fecha = new Date(a, m - 1, dd);
            const li = document.createElement('li');
            if (!d.total) li.classList.add('cero');

            const dia = document.createElement('span');
            dia.className = 'dia';
            const nombre = i === 0 ? 'Hoy' : i === 1 ? 'Ayer' : diaSemana.format(fecha);
            dia.textContent = nombre.charAt(0).toUpperCase() + nombre.slice(1);
            const sub = document.createElement('small');
            sub.textContent = diaMes.format(fecha).replace('.', '');
            dia.append(sub);

            const barra = document.createElement('span');
            barra.className = 'barra';
            barra.setAttribute('aria-hidden', 'true');
            const relleno = document.createElement('i');
            relleno.style.setProperty('--p', String(d.total / maximo));
            if (d.total) relleno.className = 'algo';
            barra.append(relleno);

            const cantidad = document.createElement('span');
            cantidad.className = 'cantidad';
            cantidad.textContent = numero.format(d.total);

            li.append(dia, barra, cantidad);
            lista.append(li);
        });
        const semana = porDia.reduce((s, d) => s + d.total, 0);
        const resumen = document.createElement('li');
        resumen.className = 'resumen';
        const total = document.createElement('span');
        total.append('Últimos 7 días: ');
        const fuerte = document.createElement('strong');
        fuerte.textContent = numero.format(semana);
        total.append(fuerte);
        const promedio = document.createElement('span');
        promedio.textContent = 'Promedio: ' + numero.format(Math.round(semana / 7)) + ' por día';
        resumen.append(total, promedio);
        lista.append(resumen);
    }

    function pintar(estado, resaltar = null) {
        // Si en Ajustes se prendió o apagó la estadística personal, la página
        // abierta quedó desactualizada: se recarga una vez para mostrar la nueva.
        if (typeof estado.personalActiva === 'boolean' && estado.personalActiva !== !!CONFIG.personal) {
            let yaRecargo = false;
            try { yaRecargo = sessionStorage.getItem('mantras.recarga') === String(estado.personalActiva); } catch {}
            if (!yaRecargo) {
                try { sessionStorage.setItem('mantras.recarga', String(estado.personalActiva)); } catch {}
                location.reload();
                return;
            }
        }
        animarNumero($('#total'), estado.total);
        animarNumero($('#hoy'), estado.hoy);
        animarNumero($('#practicantes'), estado.practicantes);
        animarNumero($('#ofrendas'), estado.ofrendas);
        pintarPersonal(estado.personal);

        const meta = estado.meta || CONFIG.meta;
        const progreso = Math.min(estado.total / meta, 1);
        anillo.style.strokeDashoffset = CIRCUNFERENCIA * (1 - progreso);
        $('#meta-texto').textContent = estado.total >= meta
            ? `¡Meta de ${numero.format(meta)} alcanzada!`
            : `de ${numero.format(meta)} · ${porcentaje(estado.total, meta)}%`;

        pintarRecientes(estado.recientes, estado.ahora, resaltar);
        pintarPorDia(estado.porDia);
    }

    function pintarPersonal(personal) {
        const mio = $('#mio');
        const panel = $('#personal');
        if (!mio || !panel) return; // estadística personal apagada
        $('#mio-ayuda').hidden = !!personal;
        panel.hidden = !personal;
        if (!personal) {
            mostrados.delete(mio);
            mio.textContent = '—';
            return;
        }
        animarNumero(mio, personal.total);
        animarNumero($('#personal-total'), personal.total);
        animarNumero($('#personal-hoy'), personal.hoy);
        animarNumero($('#personal-ofrendas'), personal.ofrendas);
        $('#personal-desde').textContent = personal.desde
            ? 'Practicando desde el ' + new Date(personal.desde * 1000)
                .toLocaleDateString('es-AR', { day: 'numeric', month: 'long', year: 'numeric' })
            : 'Todavía no hay ofrendas con este nombre. La próxima que sumes va a contar acá.';
    }

    async function cargar() {
        try {
            pintar(await api());
        } catch (e) {
            if (idsMostrados === null) {
                $('#recientes').innerHTML = '';
                const li = document.createElement('li');
                li.className = 'vacio';
                li.textContent = e.message;
                $('#recientes').append(li);
            }
        }
    }

    // ---------- Pétalos ----------
    function lluviaDePetalos(cantidad = 26) {
        if (movimientoReducido) return;
        for (let i = 0; i < cantidad; i++) {
            const p = document.createElement('span');
            p.className = 'petalo';
            p.style.left = Math.random() * 100 + 'vw';
            p.style.setProperty('--c', PETALOS[i % PETALOS.length]);
            p.style.setProperty('--dur', (3.2 + Math.random() * 2.8).toFixed(2) + 's');
            p.style.setProperty('--delay', (Math.random() * 0.9).toFixed(2) + 's');
            p.style.setProperty('--deriva', Math.round(Math.random() * 180 - 90) + 'px');
            p.style.setProperty('--giro', Math.round(Math.random() * 720 - 360) + 'deg');
            p.addEventListener('animationend', () => p.remove());
            document.body.append(p);
        }
    }

    // ---------- Ofrecer ----------
    const inputNombre = $('#nombre'); // no existe con la estadística personal apagada
    let esperaNombre;
    function fijarUsuario() {
        clearTimeout(esperaNombre);
        const nuevo = inputNombre.value.trim();
        if (nuevo === usuario) return;
        usuario = nuevo;
        almacen.guardar('mantras.nombre', usuario);
        cargar();
    }
    if (inputNombre) {
        inputNombre.value = usuario;
        inputNombre.addEventListener('input', () => {
            clearTimeout(esperaNombre);
            esperaNombre = setTimeout(fijarUsuario, 800);
        });
        inputNombre.addEventListener('change', fijarUsuario);
    }

    let enviando = false;
    async function ofrecer(cantidad, boton) {
        if (enviando) return false;
        if (!Number.isInteger(cantidad) || cantidad < 1) {
            avisar('Ingresá cuántas veces recitaste la oración.', true);
            return false;
        }
        if (cantidad > CONFIG.maxPorOfrenda) {
            avisar(`Podés sumar hasta ${numero.format(CONFIG.maxPorOfrenda)} por vez.`, true);
            return false;
        }
        enviando = true;
        boton.disabled = true;
        boton.setAttribute('aria-busy', 'true');
        try {
            if (inputNombre) {
                clearTimeout(esperaNombre);
                usuario = inputNombre.value.trim();
                almacen.guardar('mantras.nombre', usuario);
            }
            const estado = await api({ accion: 'sumar', cantidad });
            pintar(estado, estado.nueva);
            lluviaDePetalos();
            avisar(`✿ Se sumaron ${numero.format(cantidad)} recitaciones. ¡Cuánto mérito!`);
            return true;
        } catch (e) {
            avisar(e.message, true);
            return false;
        } finally {
            enviando = false;
            boton.disabled = false;
            boton.removeAttribute('aria-busy');
        }
    }

    async function deshacer(ofrenda) {
        const texto = `¿Deshacer la ofrenda de ${numero.format(ofrenda.cantidad)} recitaciones?`;
        if (!window.confirm(texto)) return;
        try {
            pintar(await api({ accion: 'deshacer', id: ofrenda.id }));
            avisar('Listo, se quitó esa ofrenda.');
        } catch (e) {
            avisar(e.message, true);
        }
    }

    // Formulario "Ya las conté"
    const inputCantidad = $('#cantidad');
    document.querySelectorAll('[data-sumar]').forEach((b) => {
        b.addEventListener('click', () => {
            const actual = parseInt(inputCantidad.value, 10) || 0;
            inputCantidad.value = Math.min(actual + Number(b.dataset.sumar), CONFIG.maxPorOfrenda);
        });
    });
    $('[data-limpiar]').addEventListener('click', () => { inputCantidad.value = ''; inputCantidad.focus(); });

    $('#form-cantidad').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const valor = inputCantidad.value.trim();
        const cantidad = /^\d+$/.test(valor) ? parseInt(valor, 10) : NaN;
        if (await ofrecer(cantidad, $('#ofrecer-cantidad'))) inputCantidad.value = '';
    });

    // ---------- Pestañas ----------
    const pestanas = $('.pestanas');
    const tabs = [$('#tab-cantidad'), $('#tab-mala')];
    function activar(tab) {
        for (const t of tabs) {
            const activa = t === tab;
            t.setAttribute('aria-selected', String(activa));
            t.tabIndex = activa ? 0 : -1;
            $('#' + t.getAttribute('aria-controls')).hidden = !activa;
        }
        pestanas.dataset.activa = tab.id === 'tab-mala' ? 'mala' : 'cantidad';
        almacen.guardar('mantras.pestana', pestanas.dataset.activa);
    }
    tabs.forEach((t) => {
        t.addEventListener('click', () => activar(t));
        t.addEventListener('keydown', (ev) => {
            if (ev.key === 'ArrowRight' || ev.key === 'ArrowLeft') {
                const otra = tabs[(tabs.indexOf(t) + 1) % tabs.length];
                activar(otra);
                otra.focus();
            }
        });
    });
    if (almacen.leer('mantras.pestana') === 'mala') activar(tabs[1]);

    // ---------- Mala digital ----------
    const svgCuentas = $('#cuentas');
    const NS = 'http://www.w3.org/2000/svg';
    const cuentas = [];
    for (let i = 0; i < CUENTAS_MALA; i++) {
        const angulo = ((i + 0.5) / CUENTAS_MALA) * 2 * Math.PI - Math.PI / 2;
        const c = document.createElementNS(NS, 'circle');
        c.setAttribute('cx', (150 + 134 * Math.cos(angulo)).toFixed(2));
        c.setAttribute('cy', (150 + 134 * Math.sin(angulo)).toFixed(2));
        c.setAttribute('r', '3.4');
        c.setAttribute('class', 'cuenta');
        svgCuentas.append(c);
        cuentas.push(c);
    }
    const guru = document.createElementNS(NS, 'circle');
    guru.setAttribute('cx', '150');
    guru.setAttribute('cy', '6');
    guru.setAttribute('r', '5.5');
    guru.setAttribute('class', 'guru');
    svgCuentas.append(guru);

    let mala = Math.max(0, parseInt(almacen.leer('mantras.mala') || '0', 10) || 0);
    const botonTocar = $('#tocar');
    const botonOfrecerMala = $('#mala-ofrecer');

    function pintarMala() {
        const enVuelta = mala > 0 && mala % CUENTAS_MALA === 0 ? CUENTAS_MALA : mala % CUENTAS_MALA;
        const vuelta = mala === 0 ? 1 : Math.ceil(mala / CUENTAS_MALA);
        $('#mala-cuenta').textContent = numero.format(mala);
        $('#mala-vuelta').textContent = `vuelta ${vuelta} · ${enVuelta}/${CUENTAS_MALA}`;
        cuentas.forEach((c, i) => {
            c.classList.toggle('encendida', i < enVuelta);
            c.classList.toggle('ultima', i === enVuelta - 1);
        });
        botonOfrecerMala.disabled = mala === 0;
        botonOfrecerMala.querySelector('span').textContent = mala === 0
            ? 'Ofrecer al total'
            : `Ofrecer ${numero.format(mala)}`;
        almacen.guardar('mantras.mala', String(mala));
    }

    function contar() {
        mala++;
        pintarMala();
        botonTocar.classList.remove('pulso');
        void botonTocar.offsetWidth;
        botonTocar.classList.add('pulso');
        if (mala % CUENTAS_MALA === 0) {
            navigator.vibrate?.([70, 50, 70]);
            avisar(`✨ Vuelta ${mala / CUENTAS_MALA} completa`);
        } else {
            navigator.vibrate?.(8);
        }
    }

    botonTocar.addEventListener('click', contar);
    document.addEventListener('keydown', (ev) => {
        if (ev.code !== 'Space' || $('#panel-mala').hidden) return;
        if (ev.target.closest('input, textarea, button')) return;
        ev.preventDefault();
        contar();
    });
    $('#mala-restar').addEventListener('click', () => { if (mala > 0) { mala--; pintarMala(); } });
    $('#mala-reiniciar').addEventListener('click', () => {
        if (mala === 0) return;
        if (window.confirm(`¿Reiniciar la cuenta de ${numero.format(mala)} sin ofrecerla?`)) { mala = 0; pintarMala(); }
    });
    botonOfrecerMala.addEventListener('click', async () => {
        if (await ofrecer(mala, botonOfrecerMala)) { mala = 0; pintarMala(); }
    });
    pintarMala();

    // ---------- Instalar como app ----------
    const botonInstalar = $('#instalar');
    const instructivo = $('#instructivo');
    const esIOS = /iphone|ipad|ipod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const yaInstalada = () => window.__pwaInstalar?.instalada
        || window.matchMedia('(display-mode: standalone)').matches
        || navigator.standalone === true;

    function actualizarBotonInstalar() {
        // Una vez visible queda visible (salvo que se instale): quien descartó
        // el aviso sin querer puede reintentar desde el instructivo.
        const mostrar = !yaInstalada() && (esIOS || window.__pwaInstalar?.aviso || !botonInstalar.hidden);
        botonInstalar.hidden = !mostrar;
    }

    function mostrarInstructivo() {
        $('#instructivo-texto').textContent = esIOS
            ? 'En Safari, tocá el botón Compartir (el cuadrado con la flecha hacia arriba) y elegí «Agregar a inicio».'
            : 'Abrí el menú del navegador (⋮) y elegí «Instalar app» o «Agregar a la pantalla de inicio».';
        if (typeof instructivo.showModal === 'function') instructivo.showModal();
        else avisar($('#instructivo-texto').textContent);
    }

    botonInstalar.addEventListener('click', async () => {
        const aviso = window.__pwaInstalar?.aviso;
        if (!aviso) { mostrarInstructivo(); return; }
        window.__pwaInstalar.aviso = null; // el aviso de Chrome se usa una sola vez
        aviso.prompt();
        const { outcome } = await aviso.userChoice;
        if (outcome === 'accepted') avisar('🪷 ¡Listo! La app quedó instalada.');
    });
    instructivo.addEventListener('click', (ev) => { if (ev.target === instructivo) instructivo.close(); });
    window.addEventListener('pwa:instalable', actualizarBotonInstalar);
    window.addEventListener('pwa:instalada', () => { botonInstalar.hidden = true; });
    actualizarBotonInstalar();

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('sw.js?v=1', { scope: './' }).catch(() => {});
        });
    }

    // ---------- Tarjetas que se dan vuelta al tocarlas ----------
    // Sin botón ni pista a propósito. La del total esconde una cita (easter egg);
    // la de recientes, el acumulado por día.
    function volteable(tarjeta) {
        const frente = tarjeta.querySelector('.cara-frente');
        const dorso = tarjeta.querySelector('.cara-dorso');
        let girando = false;

        function cambiarCara() {
            const aDorso = dorso.hidden;
            dorso.hidden = !aDorso;
            frente.hidden = aDorso;
        }

        tarjeta.addEventListener('click', async (ev) => {
            if (girando || ev.target.closest('button, a, input, select, textarea')) return; // p. ej. «Deshacer»
            if (String(window.getSelection?.() || '') !== '') return; // estaba seleccionando texto
            if (movimientoReducido || typeof tarjeta.animate !== 'function') { cambiarCara(); return; }
            girando = true;
            const ida = dorso.hidden ? 1 : -1;
            try {
                await tarjeta.animate(
                    [{ transform: 'perspective(1400px) rotateY(0deg)' },
                     { transform: `perspective(1400px) rotateY(${90 * ida}deg)` }],
                    { duration: 260, easing: 'cubic-bezier(.55, 0, .9, .45)' }).finished;
                cambiarCara();
                await tarjeta.animate(
                    [{ transform: `perspective(1400px) rotateY(${-90 * ida}deg)` },
                     { transform: 'perspective(1400px) rotateY(0deg)' }],
                    { duration: 380, easing: 'cubic-bezier(.2, .8, .3, 1.15)' }).finished;
            } catch { /* animación cancelada */ }
            girando = false;
        });
    }
    volteable($('#tarjeta-total'));
    volteable($('#tarjeta-recientes'));

    // ---------- Arranque y actualización periódica ----------
    cargar();
    setInterval(() => { if (!document.hidden) cargar(); }, 20000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) cargar(); });
})();
