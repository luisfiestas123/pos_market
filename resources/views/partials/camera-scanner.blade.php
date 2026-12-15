{{--
    Lector de códigos con la cámara. Uso: CameraScanner.open(async code => 'mensaje' | false)
    Si la función devuelve false, la cámara se cierra; si devuelve un texto, se muestra y sigue leyendo.
    Necesita HTTPS (o localhost) y un navegador con BarcodeDetector (Chrome en Android).
--}}
<script>
    window.CameraScanner = {
        active: null,

        /** Motivo por el que no se puede usar, o '' si está disponible. */
        problem() {
            if (!window.isSecureContext) return 'La cámara solo funciona cuando el sistema se abre con https://';
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return 'Este equipo no permite usar la cámara desde el navegador.';
            if (!('BarcodeDetector' in window)) return 'Este navegador no puede leer códigos con la cámara. Usa Chrome en Android.';
            return '';
        },
        /** En celular y tablet el botón siempre se ve: si algo falta, al tocarlo se explica qué es. */
        visible() { return !this.problem() || window.matchMedia('(pointer: coarse)').matches; },

        async open(onCode) {
            if (this.active) return;
            const problem = this.problem();
            if (problem) { alert(problem); return; }

            const job = this.active = { stream: null, timer: null, closed: false };
            const box = document.createElement('div');
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-label', 'Leer código con la cámara');
            box.style.cssText = 'position:fixed;inset:0;z-index:100;background:#000;color:#fff;display:flex;flex-direction:column';
            box.innerHTML = `
                <div style="position:relative;flex:1;min-height:0;overflow:hidden">
                    <video playsinline muted style="width:100%;height:100%;object-fit:cover"></video>
                    <div style="position:absolute;left:8%;right:8%;top:50%;height:130px;margin-top:-65px;border:3px solid #fff;border-radius:14px;box-shadow:0 0 0 9999px rgba(0,0,0,.35)"></div>
                </div>
                <p data-msg aria-live="polite" style="margin:0;padding:14px 16px;text-align:center;font-size:17px;font-weight:600">Abriendo la cámara…</p>
                <div style="display:flex;gap:10px;padding:0 16px 20px">
                    <button type="button" data-torch hidden style="flex:1;padding:14px;border:1px solid #fff;border-radius:12px;font-size:16px">Luz</button>
                    <button type="button" data-close style="flex:1;padding:14px;border-radius:12px;background:#16a34a;font-size:16px;font-weight:700">Listo</button>
                </div>`;
            document.body.appendChild(box);
            const video = box.querySelector('video'), msg = box.querySelector('[data-msg]'), torch = box.querySelector('[data-torch]');

            const close = () => {
                if (job.closed) return;
                job.closed = true;
                clearTimeout(job.timer);
                if (job.stream) job.stream.getTracks().forEach(t => t.stop()); // apaga la cámara de verdad
                document.removeEventListener('visibilitychange', onHide);
                document.removeEventListener('keydown', onKey);
                box.remove();
                if (this.active === job) this.active = null;
            };
            const onHide = () => { if (document.hidden) close(); };
            const onKey = e => { if (e.key === 'Escape') close(); };
            document.addEventListener('visibilitychange', onHide);
            document.addEventListener('keydown', onKey);
            box.querySelector('[data-close]').onclick = close;
            job.close = close;

            try {
                const wanted = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'qr_code'];
                const formats = (await BarcodeDetector.getSupportedFormats()).filter(f => wanted.includes(f));
                if (!formats.length) throw Object.assign(new Error(), { name: 'NoFormats' });
                const detector = new BarcodeDetector({ formats });

                const stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } });
                if (job.closed) { stream.getTracks().forEach(t => t.stop()); return; } // se cerró mientras pedía permiso
                job.stream = stream;
                video.srcObject = stream;
                await video.play();

                const track = stream.getVideoTracks()[0];
                if (track.getCapabilities && track.getCapabilities().torch) {
                    let on = false;
                    torch.hidden = false;
                    torch.onclick = () => track.applyConstraints({ advanced: [{ torch: on = !on }] }).catch(() => {});
                }
                msg.textContent = 'Pon el código dentro del recuadro';

                // Un código se acepta al leerlo dos veces seguidas, y no se repite hasta que sale de la imagen
                let candidate = '', accepted = '', acceptedSeen = 0;
                const tick = async () => {
                    if (job.closed) return;
                    try {
                        const found = (await detector.detect(video)).map(b => b.rawValue.trim()).filter(Boolean);
                        const now = Date.now();
                        if (accepted && found.includes(accepted)) acceptedSeen = now;
                        else if (accepted && now - acceptedSeen > 900) accepted = '';

                        const code = found.find(c => c !== accepted) || '';
                        if (code && code === candidate && !job.closed) {
                            accepted = code; acceptedSeen = now; candidate = '';
                            this.beep();
                            msg.textContent = 'Buscando ' + code + '…';
                            const result = await onCode(code);
                            if (document.activeElement) document.activeElement.blur(); // que no salte el teclado
                            if (result === false) { close(); return; }
                            msg.textContent = result || code;
                            acceptedSeen = Date.now();
                        } else {
                            candidate = code;
                        }
                    } catch (e) { /* un cuadro que no se pudo leer: se intenta con el siguiente */ }
                    if (!job.closed) job.timer = setTimeout(tick, 120);
                };
                tick();
            } catch (e) {
                const why = {
                    NotAllowedError: 'No hay permiso para usar la cámara. Actívalo en el candado de la barra de direcciones.',
                    NotFoundError: 'No se encontró una cámara en este equipo.',
                    NotReadableError: 'Otra aplicación está usando la cámara.',
                    NoFormats: 'Este equipo no puede leer códigos de barras con la cámara.',
                }[e.name] || 'No se pudo abrir la cámara.';
                if (!job.closed) { msg.textContent = why; video.remove(); }
            }
        },

        beep() {
            try { navigator.vibrate && navigator.vibrate(80); } catch (e) {}
            try {
                this.audio = this.audio || new (window.AudioContext || window.webkitAudioContext)();
                const o = this.audio.createOscillator(), g = this.audio.createGain();
                o.frequency.value = 1200; g.gain.value = 0.15;
                o.connect(g); g.connect(this.audio.destination);
                o.start(); o.stop(this.audio.currentTime + 0.08);
            } catch (e) {}
        },
    };
</script>
