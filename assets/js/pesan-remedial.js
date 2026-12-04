/* Each portfolio form owns its camera stream and selected file. */
(() => {
    'use strict';
    document.querySelectorAll('[data-remedial-task][data-type="portofolio"]').forEach(form => {
        const cameraFile=form.querySelector('[data-camera-file]'),file=form.querySelector('[data-portfolio-file]');
        const panel=form.querySelector('[data-camera-panel]'),video=panel.querySelector('video');
        const status=form.querySelector('[data-file-status]'),preview=form.querySelector('[data-photo-preview]');
        let stream=null,url=null,opening=false,generation=0;
        function close(){generation++;stream?.getTracks().forEach(track=>track.stop());stream=null;video.srcObject=null;panel.hidden=true;}
        function show(input){
            if(!input.files.length)return;
            (input===cameraFile?file:cameraFile).value='';
            if(url)URL.revokeObjectURL(url);url=null;preview.hidden=true;
            const chosen=input.files[0];status.textContent='Dipilih: '+chosen.name;
            if(chosen.size>10*1024*1024){status.textContent='File terlalu besar. Maksimal 10 MB.';input.value='';return;}
            if(['image/jpeg','image/png','image/webp'].includes(chosen.type)){url=URL.createObjectURL(chosen);preview.src=url;preview.hidden=false;}
        }
        file.addEventListener('change',()=>{close();show(file);});cameraFile.addEventListener('change',()=>{close();show(cameraFile);});
        form.querySelector('[data-camera-open]').addEventListener('click',async()=>{
            if(opening)return;
            if(/Android|iPhone|iPad/i.test(navigator.userAgent)||!navigator.mediaDevices?.getUserMedia||!window.isSecureContext){cameraFile.click();return;}
            close();const current=generation;opening=true;
            try{const next=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});
                if(current!==generation){next.getTracks().forEach(track=>track.stop());return;}
                stream=next;video.srcObject=stream;panel.hidden=false;await video.play();status.textContent='Kamera aktif. Tekan Ambil foto.';
            }catch{close();status.textContent='Kamera belum dapat dibuka. Izinkan akses kamera atau gunakan Pilih file.';}
            finally{opening=false;}
        });
        form.querySelector('[data-camera-close]').addEventListener('click',close);
        form.querySelector('[data-camera-capture]').addEventListener('click',()=>{
            if(!video.videoWidth||!stream){status.textContent='Tunggu sampai gambar kamera terlihat.';return;}
            const current=generation,canvas=document.createElement('canvas'),scale=Math.min(1,2000/video.videoWidth);canvas.width=Math.round(video.videoWidth*scale);canvas.height=Math.round(video.videoHeight*scale);canvas.getContext('2d').drawImage(video,0,0,canvas.width,canvas.height);
            canvas.toBlob(blob=>{if(!blob||current!==generation)return;try{const transfer=new DataTransfer();transfer.items.add(new File([blob],'Portofolio-kamera.jpg',{type:'image/jpeg'}));cameraFile.files=transfer.files;show(cameraFile);close();}catch{status.textContent='Gunakan tombol Pilih file untuk mengunggah foto dari perangkat.';close();}},'image/jpeg',.88);
        });
        form.addEventListener('submit',event=>{if(!file.files.length&&!cameraFile.files.length){event.preventDefault();status.textContent='Ambil foto atau pilih file terlebih dahulu.';file.focus();return;}close();});
        document.addEventListener('visibilitychange',()=>{if(document.hidden)close();});window.addEventListener('pagehide',()=>{close();if(url)URL.revokeObjectURL(url);});
    });
})();
