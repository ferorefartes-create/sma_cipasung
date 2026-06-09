(function () {
    const root = document.querySelector('[data-qr-terminal]');

    if (! root) {
        return;
    }

    const readerId = root.dataset.readerId || 'qr-reader';
    const endpoint = root.dataset.endpoint;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const statusBox = document.getElementById(root.dataset.statusId || 'scan-status');
    const cameraSelect = document.getElementById(root.dataset.cameraSelectId || 'camera-select');
    const startButton = document.getElementById(root.dataset.startButtonId || 'camera-start');
    const stopButton = document.getElementById(root.dataset.stopButtonId || 'camera-stop');
    const modeInputs = document.querySelectorAll(`[name="${root.dataset.modeName || 'jenis_scan'}"]`);
    let scanner = null;
    let locked = false;
    let running = false;

    const setStatus = (message, type = 'info') => {
        if (! statusBox) return;
        statusBox.textContent = message;
        statusBox.className = `scan-status ${type}`;
    };

    const selectedMode = () => {
        const checked = Array.from(modeInputs).find((input) => input.checked);
        return checked?.value || 'masuk';
    };

    const speak = (text) => {
        if (! text || ! window.speechSynthesis) return;

        window.speechSynthesis.cancel();
        const utterance = new SpeechSynthesisUtterance(text);
        utterance.lang = 'id-ID';
        utterance.rate = 0.95;
        utterance.pitch = 1;
        window.speechSynthesis.speak(utterance);
    };

    const postScan = async (rawValue) => {
        if (locked) return;
        locked = true;
        const jenisScan = selectedMode();
        setStatus(`QR terbaca, menyimpan presensi ${jenisScan}...`, 'info');

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ kode_qr: rawValue, jenis_scan: jenisScan }),
            });
            const data = await response.json();

            if (! response.ok) {
                const firstError = data.errors ? Object.values(data.errors)[0][0] : null;
                throw new Error(firstError || data.message || 'QR tidak valid.');
            }

            setStatus(data.message, 'success');
            speak(data.speech);
            setTimeout(() => {
                locked = false;
                setStatus('Siap scan kartu berikutnya.', 'info');
            }, 2400);
        } catch (error) {
            setStatus(error.message || 'Presensi gagal disimpan.', 'error');
            setTimeout(() => {
                locked = false;
                setStatus('Arahkan kartu QR guru ke kamera.', 'info');
            }, 2800);
        }
    };

    const fillCameras = async () => {
        if (! window.Html5Qrcode) {
            setStatus('Library scanner belum termuat. Gunakan input manual.', 'error');
            return [];
        }

        const cameras = await Html5Qrcode.getCameras();

        if (cameraSelect) {
            cameraSelect.innerHTML = '';
            cameras.forEach((camera, index) => {
                const option = document.createElement('option');
                option.value = camera.id;
                option.textContent = camera.label || `Kamera ${index + 1}`;
                cameraSelect.appendChild(option);
            });
        }

        return cameras;
    };

    const start = async () => {
        if (running) return;

        try {
            const cameras = cameraSelect?.options.length ? [] : await fillCameras();
            const cameraId = cameraSelect?.value || cameras[0]?.id;

            if (! cameraId) {
                setStatus('Kamera tidak ditemukan. Pastikan perangkat kamera aktif.', 'error');
                return;
            }

            scanner = scanner || new Html5Qrcode(readerId, false);
            await scanner.start(
                cameraId,
                {
                    fps: 12,
                    qrbox: (viewfinderWidth, viewfinderHeight) => {
                        const edge = Math.floor(Math.min(viewfinderWidth, viewfinderHeight) * 0.72);
                        return { width: edge, height: edge };
                    },
                    aspectRatio: 1.333,
                },
                (decodedText) => postScan(decodedText)
            );

            running = true;
            setStatus('Arahkan kartu QR guru ke kamera.', 'info');
        } catch (error) {
            setStatus(error.message || 'Kamera tidak dapat dibuka.', 'error');
        }
    };

    const stop = async () => {
        if (! scanner || ! running) return;

        await scanner.stop();
        running = false;
        setStatus('Kamera dihentikan.', 'info');
    };

    startButton?.addEventListener('click', start);
    stopButton?.addEventListener('click', stop);
    cameraSelect?.addEventListener('change', async () => {
        await stop();
        await start();
    });

    fillCameras().then(start).catch((error) => {
        setStatus(error.message || 'Kamera tidak dapat diakses. Gunakan input manual.', 'error');
    });
})();
