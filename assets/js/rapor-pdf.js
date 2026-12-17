/* Direct PDF export of the already-authorized regular report preview. */
(() => {
    'use strict';
    const assetRoot = new URL('../vendor/rapor-pdf/', document.currentScript.src);
    let dependencies;
    const load = name => new Promise((resolve, reject) => {
        const script = document.createElement('script');
        const timer = setTimeout(() => { script.remove(); reject(new Error('Komponen PDF belum selesai dimuat. Periksa koneksi lalu coba lagi.')); }, 30000);
        script.src = new URL(name, assetRoot).href;
        script.onload = () => { clearTimeout(timer); resolve(); };
        script.onerror = () => { clearTimeout(timer); script.remove(); reject(new Error('Komponen PDF belum tersedia. Muat ulang halaman atau hubungi admin.')); };
        document.head.append(script);
    });
    async function prepare() {
        if (!dependencies) dependencies = (async () => {
            if (!window.html2canvas) await load('html2canvas-1.4.1.min.js');
            if (!window.jspdf?.jsPDF) await load('jspdf-4.2.1.umd.min.js');
            if (!window.html2canvas || !window.jspdf?.jsPDF) throw new Error('Komponen PDF tidak dapat digunakan. Muat ulang halaman.');
        })().catch(error => { dependencies = null; throw error; });
        await dependencies;
    }
    window.RaporPdf = {
        async download(filename, progress) {
            const sheets = [...document.querySelectorAll('.report > .sheet')];
            if (!document.body.classList.contains('print-ready') || !sheets.length || sheets.length % 2) throw new Error('Rapor belum siap. Periksa pembagian halaman terlebih dahulu.');
            progress('Menyiapkan unduhan PDF...');
            await prepare();
            await document.fonts.ready;
            const pdf = new window.jspdf.jsPDF({orientation:'portrait', unit:'mm', format:[210,330], compress:true});
            pdf.setProperties({title:filename.replace(/\.pdf$/i,''), subject:'Rapor siswa SMKS Jaya Buana'});
            for (let index = 0; index < sheets.length; index++) {
                const sheet = sheets[index];
                if ([...sheet.querySelectorAll('img')].some(img => !img.complete || !img.naturalWidth)) throw new Error('Ada gambar rapor yang belum termuat. Muat ulang halaman lalu coba lagi.');
                progress(`Membuat PDF: halaman ${index + 1} dari ${sheets.length}...`);
                await new Promise(resolve => setTimeout(resolve, 0));
                let canvas;
                try {
                    canvas = await window.html2canvas(sheet, {
                        scale:2, backgroundColor:'#ffffff', logging:false, useCORS:true,
                        width:sheet.offsetWidth, height:sheet.offsetHeight,
                        windowWidth:Math.max(document.documentElement.clientWidth, sheet.offsetWidth + 40),
                        onclone: (_doc, element) => { element.style.boxShadow='none'; element.style.margin='0'; element.style.border='0'; element.style.outline='none'; }
                    });
                    if (!canvas.width || !canvas.height) throw new Error('Halaman PDF tidak dapat dibuat. Coba kembali.');
                    if (index) pdf.addPage([210,330], 'portrait');
                    // Match the tighter F4 print margin: 5 mm around a 200 x 319 mm sheet.
                    pdf.addImage(canvas.toDataURL('image/jpeg', 0.95), 'JPEG', 5, 5, 200, 319);
                } finally { if (canvas) { canvas.width=1; canvas.height=1; } }
            }
            const blob = pdf.output('blob');
            if (!blob.size) throw new Error('PDF kosong. Silakan coba kembali.');
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href=url; link.download=filename; link.hidden=true;
            document.body.append(link); link.click(); link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 60000);
            progress('PDF selesai dibuat. Periksa unduhan perangkat Anda.');
        }
    };
})();
