/* Keep each task's file, camera and upload state isolated. */
(() => {
    'use strict';
    document.querySelectorAll('[data-remedial-task]').forEach(form => {
        const portfolio = form.dataset.type === 'portofolio';
        const button = form.querySelector('[data-submit-answer]') || form.querySelector('.remedial-send button');
        const feedback = form.querySelector('[data-submit-feedback]');
        const progress = form.querySelector('[data-upload-progress]');
        if (!button || !feedback || !progress) return;
        const originalButton = button.innerHTML;
        const limit = Math.min(10 * 1024 * 1024, Number(form.dataset.uploadLimit) || 10 * 1024 * 1024);
        const cameraFile = form.querySelector('[data-camera-file]'), file = form.querySelector('[data-portfolio-file]');
        const panel = form.querySelector('[data-camera-panel]'), video = panel?.querySelector('video');
        const status = form.querySelector('[data-file-status]'), preview = form.querySelector('[data-photo-preview]');
        let stream = null, previewUrl = null, opening = false, cameraVersion = 0, fileVersion = 0;
        let selected = null, selectedKey = null, processing = Promise.resolve(), sending = false, submitted = false;
        function message(text, kind = 'info') {
            feedback.textContent = text; feedback.dataset.state = kind; feedback.hidden = false;
        }
        function error(text) { message(text, 'error'); feedback.scrollIntoView({block: 'nearest', behavior: 'smooth'}); }
        function closeCamera() {
            cameraVersion++; stream?.getTracks().forEach(track => track.stop()); stream = null;
            if (video) video.srcObject = null; if (panel) panel.hidden = true;
        }
        function canvasBlob(canvas, quality) {
            return new Promise((resolve, reject) => {
                const timer = setTimeout(() => reject(new Error('Foto belum dapat diproses. Pilih ulang foto JPG atau gunakan Pilih file.')), 20000);
                try { canvas.toBlob(blob => { clearTimeout(timer); blob ? resolve(blob) : reject(new Error('Foto tidak dapat diproses. Pilih foto JPG lain.')); }, 'image/jpeg', quality); }
                catch (e) { clearTimeout(timer); reject(e); }
            });
        }
        async function photoFile(source) {
            const url = URL.createObjectURL(source), image = new Image();
            try {
                await new Promise((resolve, reject) => {
                    const timer = setTimeout(() => reject(new Error('Foto terlalu lama dibaca. Coba foto JPG yang lebih kecil.')), 20000);
                    image.onload = () => { clearTimeout(timer); resolve(); };
                    image.onerror = () => { clearTimeout(timer); reject(new Error('Format foto tidak dapat dibaca di perangkat ini. Pilih foto JPG, PNG, atau WEBP.')); };
                    image.src = url;
                });
                if (!image.naturalWidth || !image.naturalHeight) throw new Error('Foto kosong atau rusak. Ambil ulang foto.');
                let maxSide = 2000, quality = .84, blob;
                const canvas = document.createElement('canvas');
                for (let attempt = 0; attempt < 5; attempt++) {
                    const scale = Math.min(1, maxSide / Math.max(image.naturalWidth, image.naturalHeight));
                    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale)); canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
                    const context = canvas.getContext('2d'); if (!context) throw new Error('Perangkat belum dapat mengolah foto. Pilih file JPG yang lebih kecil.');
                    context.fillStyle = '#fff'; context.fillRect(0, 0, canvas.width, canvas.height); context.drawImage(image, 0, 0, canvas.width, canvas.height);
                    blob = await canvasBlob(canvas, quality);
                    if (blob.size <= limit) break; maxSide = Math.round(maxSide * .72); quality -= .08;
                }
                if (!blob || blob.size > limit) throw new Error('Foto masih terlalu besar. Gunakan foto dengan ukuran lebih kecil.');
                const supported = /\.(jpe?g|png|webp)$/i.test(source.name);
                if (supported && source.size <= blob.size && source.size <= limit) return source;
                return new File([blob], (source.name.replace(/\.[^.]+$/, '') || 'Foto-portofolio') + '.jpg', {type: 'image/jpeg'});
            } finally { URL.revokeObjectURL(url); image.onload = image.onerror = null; }
        }
        function selectFile(source, key) {
            const current = ++fileVersion; selected = null; selectedKey = key;
            if (previewUrl) URL.revokeObjectURL(previewUrl); previewUrl = null; preview.hidden = true;
            if (!source) { status.textContent = 'Belum ada file dipilih.'; processing = Promise.resolve(); return; }
            status.textContent = 'Menyiapkan: ' + source.name; message('Menyiapkan foto atau file. Mohon tunggu.');
            processing = (async () => {
                try {
                    const image = /^image\//i.test(source.type) || /\.(jpe?g|png|webp|heic|heif)$/i.test(source.name);
                    let ready;
                    if (image) ready = await photoFile(source);
                    else {
                        if (!/\.(pdf|docx)$/i.test(source.name)) throw new Error('Pilih JPG, PNG, WEBP, PDF, atau DOCX.');
                        if (source.size > limit) throw new Error('File terlalu besar. Batas unggah perangkat/server: ' + (limit / 1048576).toFixed(1) + ' MB.');
                        ready = source;
                    }
                    if (current !== fileVersion) return;
                    selected = ready; status.textContent = 'Siap dikirim: ' + ready.name + ' (' + (ready.size / 1048576).toFixed(2) + ' MB)';
                    if (/^image\//.test(ready.type)) { previewUrl = URL.createObjectURL(ready); preview.src = previewUrl; preview.hidden = false; }
                    message('File siap. Tekan Kirim jawaban remedial.');
                } catch (e) { if (current === fileVersion) { status.textContent = 'File belum siap dikirim.'; error(e.message || 'Foto belum dapat diproses. Pilih ulang file.'); } }
            })();
        }
        if (portfolio) {
            file.addEventListener('change', () => { closeCamera(); cameraFile.value = ''; selectFile(file.files[0], file.name); });
            cameraFile.addEventListener('change', () => { closeCamera(); file.value = ''; selectFile(cameraFile.files[0], cameraFile.name); });
            form.querySelector('[data-camera-open]').addEventListener('click', async () => {
                if (opening || sending) return;
                if (/Android|iPhone|iPad/i.test(navigator.userAgent) || !navigator.mediaDevices?.getUserMedia || !window.isSecureContext) { cameraFile.click(); return; }
                closeCamera(); const current = cameraVersion; opening = true;
                try {
                    const next = await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}}, audio: false});
                    if (current !== cameraVersion) { next.getTracks().forEach(track => track.stop()); return; }
                    stream = next; video.srcObject = stream; panel.hidden = false; await video.play(); status.textContent = 'Kamera aktif. Tekan Ambil foto.';
                } catch { closeCamera(); error('Kamera belum dapat dibuka. Izinkan kamera atau gunakan Pilih file.'); }
                finally { opening = false; }
            });
            form.querySelector('[data-camera-close]').addEventListener('click', closeCamera);
            form.querySelector('[data-camera-capture]').addEventListener('click', async () => {
                if (!video.videoWidth || !stream) { error('Tunggu sampai gambar kamera terlihat.'); return; }
                const current = cameraVersion;
                try {
                    const canvas = document.createElement('canvas'), scale = Math.min(1, 2000 / Math.max(video.videoWidth, video.videoHeight));
                    canvas.width = Math.round(video.videoWidth * scale); canvas.height = Math.round(video.videoHeight * scale);
                    const context = canvas.getContext('2d'); if (!context) throw new Error('Kamera belum dapat mengambil foto. Gunakan Pilih file.');
                    context.drawImage(video, 0, 0, canvas.width, canvas.height);
                    const blob = await canvasBlob(canvas, .84); if (current !== cameraVersion) return;
                    const photo = new File([blob], 'Portofolio-kamera.jpg', {type: 'image/jpeg'});
                    file.value = ''; try { const transfer = new DataTransfer(); transfer.items.add(photo); cameraFile.files = transfer.files; } catch { /* The selected Blob is submitted directly on browsers without assignable FileList. */ }
                    selectFile(photo, cameraFile.name); closeCamera();
                } catch (e) { closeCamera(); error(e.message || 'Foto belum berhasil diambil. Gunakan Pilih file.'); }
            });
        }
        form.addEventListener('invalid', () => error('Periksa isian jawaban yang belum lengkap sebelum mengirim.'), true);
        form.addEventListener('submit', async event => {
            event.preventDefault(); if (sending || submitted) return;
            sending = true; button.disabled = true; button.textContent = 'Menyiapkan kiriman...';
            let restoreControls = () => {};
            function recover(text) { sending = false; restoreControls(); button.disabled = false; button.innerHTML = originalButton; progress.hidden = true; error(text); }
            try {
                let prepared; do { prepared = processing; await prepared; } while (prepared !== processing);
                if (portfolio && !selected) { recover('Foto/file belum siap. Ambil foto atau pilih file yang valid terlebih dahulu.'); return; }
                if (!form.checkValidity()) { recover('Periksa isian jawaban.'); form.reportValidity(); return; }
                const data = new FormData(form); data.delete('foto_kamera'); data.delete('file_portofolio');
                if (portfolio) data.append(selectedKey || 'file_portofolio', selected, selected.name);
                const controls = [...form.querySelectorAll('input, textarea, select, button')].map(control => [control, control.disabled]);
                restoreControls = () => controls.forEach(([control, wasDisabled]) => { control.disabled = wasDisabled; });
                controls.forEach(([control]) => { control.disabled = true; });
                closeCamera(); progress.hidden = false; progress.value = 0; button.textContent = 'Mengirim jawaban...'; message('Mengirim jawaban. Jangan tutup halaman ini.');
                const xhr = new XMLHttpRequest(); let finished = false, checking = false;
                const taskId = String(data.get('id'));
                const fail = text => { if (finished) return; finished = true; recover(text); };
                // A hidden input named action shadows form.action; read the attribute explicitly.
                const endpoint = new URL(form.getAttribute('action') || location.href, location.href); endpoint.hash = '';
                const receiptUrl = new URL(endpoint.href); receiptUrl.hash = 'pesan-' + taskId;
                function accept(text, redirect) {
                    if (finished) return;
                    finished = true; submitted = true; sending = false; progress.value = 100; button.textContent = 'Sudah dikumpulkan'; message(text || 'Jawaban berhasil dikumpulkan.', 'success');
                    try { const destination = new URL(redirect || receiptUrl.href, location.href); if (destination.origin === location.origin) setTimeout(() => location.assign(destination.href), 800); } catch { /* Confirmed receipt remains visible if navigation is unavailable. */ }
                }
                function htmlReceipt(text) {
                    if (!text || !text.includes('pesan-' + taskId)) return null;
                    const doc = new DOMParser().parseFromString(text, 'text/html');
                    const task = doc.getElementById('pesan-' + taskId)?.querySelector('.remedial-task-sheet');
                    return task ? {id: taskId, submitted: task.classList.contains('is-submitted')} : null;
                }
                function readStatus() {
                    return new Promise((resolve, reject) => {
                        const request = new XMLHttpRequest(), url = new URL(endpoint.href);
                        url.hash = ''; url.searchParams.set('remedial_status', taskId); url.searchParams.set('_receipt', Date.now());
                        request.open('GET', url.href); request.timeout = 15000;
                        request.setRequestHeader('X-Remedial-Status', '1');
                        request.onload = () => {
                            if (request.status < 200 || request.status >= 300 || /login\.php/.test(request.responseURL || '')) { reject(new Error('Status tugas belum dapat diperiksa. Buka kembali tugas untuk melihat apakah jawaban sudah terkumpul.')); return; }
                            let state; try { state = JSON.parse(request.responseText); } catch { state = htmlReceipt(request.responseText); }
                            if (state && String(state.id) === taskId && typeof state.submitted === 'boolean') resolve(state);
                            else reject(new Error('Server belum dapat memeriksa status tugas. Minta admin memasang paket pembaruan remedial lengkap. Jawaban di halaman ini tetap tersedia.'));
                        };
                        request.onerror = request.ontimeout = request.onabort = () => reject(new Error('Koneksi ke server belum stabil. Periksa status tugas sebelum mengirim ulang. Jawaban dan file di halaman ini tetap tersedia.'));
                        request.send();
                    });
                }
                async function verifyReceipt(responseText) {
                    if (finished || checking) return;
                    checking = true; button.textContent = 'Memeriksa status tugas...'; message('Memeriksa langsung ke server apakah jawaban sudah terkumpul. Mohon tunggu.');
                    try {
                        let state = htmlReceipt(responseText);
                        if (!state?.submitted) state = await readStatus();
                        if (state.submitted) {
                            if (state.file_available === false) { fail('Jawaban sudah tercatat, tetapi file portofolio tidak ditemukan. Hubungi guru/admin untuk memeriksa berkas. Jangan kirim ulang.'); return; }
                            accept('Jawaban sudah diterima dan tercatat sebagai dikumpulkan.');
                        } else fail('Jawaban belum tercatat sebagai dikumpulkan. Jawaban dan file masih tersedia di halaman ini; silakan coba kirim kembali.');
                    } catch (e) { fail(e.message || 'Status jawaban belum dapat dipastikan. Buka kembali tugas sebelum mengirim ulang.'); }
                }
                xhr.open('POST', endpoint.href); xhr.setRequestHeader('X-Remedial-Submit', '1'); xhr.timeout = 180000;
                xhr.upload.addEventListener('progress', e => {
                    if (finished || checking) return;
                    if (e.lengthComputable) { progress.value = Math.round(e.loaded * 100 / e.total); message(progress.value >= 100 ? 'Unggahan terkirim. Menunggu konfirmasi penyimpanan dari server...' : 'Mengirim jawaban: ' + progress.value + '%'); }
                });
                xhr.onload = () => {
                    if (finished || checking) return;
                    if (xhr.status === 413) { fail('Kiriman melebihi batas server. Pilih foto/file yang lebih kecil.'); return; }
                    if (/login\.php/.test(xhr.responseURL || '')) { fail('Sesi login berakhir. Masuk kembali melalui tab lain. Jawaban di halaman ini tetap tersedia.'); return; }
                    let result; try { result = JSON.parse(xhr.responseText); } catch { verifyReceipt(xhr.status >= 200 && xhr.status < 300 ? xhr.responseText : null); return; }
                    if (!result || typeof result !== 'object') { verifyReceipt(null); return; }
                    if (xhr.status < 200 || xhr.status >= 300 || result.ok !== true) { fail(result.message || 'Jawaban belum tersimpan. Coba lagi.'); return; }
                    accept(result.message, result.redirect);
                };
                xhr.onerror = xhr.ontimeout = xhr.onabort = () => verifyReceipt(null);
                xhr.send(data);
            } catch (e) { recover(e.message || 'Kiriman belum dapat diproses. Silakan coba lagi.'); }
        });
        window.addEventListener('beforeunload', event => { if (sending) { event.preventDefault(); event.returnValue = ''; } });
        document.addEventListener('visibilitychange', () => { if (document.hidden) closeCamera(); });
        window.addEventListener('pagehide', () => { closeCamera(); if (previewUrl) URL.revokeObjectURL(previewUrl); });
    });
})();
