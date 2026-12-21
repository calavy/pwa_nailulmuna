/**
 * Scan Kegiatan — kamera inline di login.php?scan=1 (routing otomatis via smart API).
 */
(function () {
    'use strict';

    if (typeof window.PresensiScanCamera === 'undefined') {
        return;
    }

    var smartUrlEl = document.getElementById('login-scan-smart-url');
    var loginDestEl = document.getElementById('login-scan-login-dest');
    var formOffline = document.getElementById('login-scan-form-offline');
    var inputOffline = document.getElementById('login-scan-kode-offline');
    var statusEl = document.getElementById('login-scan-status');
    var munawibPick = document.getElementById('login-scan-munawib-pick');
    var munawibTitle = document.getElementById('login-scan-munawib-title');
    var munawibSelect = document.getElementById('login-scan-munawib-select');
    var munawibConfirm = document.getElementById('login-scan-munawib-confirm');

    if (!smartUrlEl || !formOffline || !inputOffline) {
        return;
    }

    var smartUrl = smartUrlEl.value || '';
    var loginDest = loginDestEl ? loginDestEl.value || '' : '';
    var inflightCodes = Object.create(null);
    var scanner = null;
    var pendingQrCode = '';
    var pendingMunawibId = 0;
    var loginScanDecoderMode = 'native';
    var loginScanDecoderFallbackDone = false;
    var loginScanDecoderWatchTimer = null;

    function stampClientAt(body) {
        body.scan_client_at = new Date().toISOString();
        if (loginDest) {
            body.login_dest = loginDest;
        }
        return body;
    }

    function isInflight(code) {
        return !!inflightCodes[String(code || '')];
    }

    function markInflight(code) {
        inflightCodes[String(code || '')] = true;
    }

    function clearInflight(code) {
        delete inflightCodes[String(code || '')];
    }

    function showFeedback(type, msg) {
        if (window.PresensiScanFeedback && typeof window.PresensiScanFeedback.show === 'function') {
            window.PresensiScanFeedback.show(type, msg);
        }
    }

    function resetMunawibPick() {
        pendingMunawibId = 0;
        if (munawibPick) {
            munawibPick.classList.add('d-none');
        }
        if (munawibSelect) {
            munawibSelect.innerHTML = '<option value="">Pilih jadwal aktif</option>';
        }
    }

    function showMunawibPick(data, qrCode) {
        if (!munawibPick || !munawibSelect) {
            return;
        }
        pendingQrCode = qrCode;
        pendingMunawibId = parseInt(data.munawib_id, 10) || 0;
        var slots = Array.isArray(data.munawib_slots) ? data.munawib_slots : [];
        munawibSelect.innerHTML = '<option value="">Pilih jadwal aktif</option>';
        slots.forEach(function (slot) {
            var opt = document.createElement('option');
            opt.value = String(slot.kegiatan_id || '');
            var label = slot.label || slot.nama_kegiatan || ('Kegiatan #' + opt.value);
            opt.textContent = label;
            munawibSelect.appendChild(opt);
        });
        if (munawibTitle) {
            var nama = data.munawib_nama || 'Munawib';
            munawibTitle.textContent = nama + ' — pilih jadwal / pembimbing yang diwakili';
        }
        munawibPick.classList.remove('d-none');
        showFeedback(data.type || 'info', data.message || 'Pilih jadwal munawib.');
    }

    function handleRedirect(redirect, presensiMsg) {
        if (presensiMsg) {
            showFeedback('success', presensiMsg);
        }
        setTimeout(function () {
            window.location.href = redirect;
        }, presensiMsg ? 500 : 0);
    }

    function postSmart(body) {
        if (window.crypto && crypto.randomUUID) {
            body.client_uuid = crypto.randomUUID();
        }
        if (window.PresensiScanDevice) {
            body = PresensiScanDevice.attachToBody(body);
        }
        return fetch(smartUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-PWA-Offline-Sync': '1',
            },
            body: JSON.stringify(stampClientAt(body)),
        }).then(function (res) {
            return res.json().catch(function () {
                throw new Error('invalid_json');
            });
        });
    }

    function keepCameraReady() {
        if (scanner && !scanner.scanning && typeof scanner.resumeScanning === 'function') {
            scanner.resumeScanning().catch(function () {});
        }
    }

    function holdCardUntilGone(qrCode) {
        if (scanner && typeof scanner.holdUntilCodeGone === 'function') {
            scanner.holdUntilCodeGone(qrCode);
        } else if (scanner && typeof scanner.resetScanState === 'function') {
            scanner.resetScanState();
        }
        keepCameraReady();
    }

    function handleSmartResponse(data, qrCode) {
        if (data.munawib_pending) {
            showMunawibPick(data, qrCode);
            holdCardUntilGone(qrCode);
            return;
        }

        if (data.redirect) {
            var presMsg = data.presensi_message || (data.presensi_type === 'duplicate' ? data.message : '');
            handleRedirect(data.redirect, presMsg);
            return;
        }

        var type = data.type || (data.ok ? 'success' : 'warning');
        var msg = data.message || '';
        if (type === 'danger' && msg && /Kartu terbaca/i.test(msg)) {
            type = 'warning';
        }
        if (data.scan_clock && data.scan_clock.from_client_skew && msg.indexOf('Jam HP') === -1) {
            msg += ' (Jam HP tidak sinkron — dipakai waktu server.)';
        }
        showFeedback(type, msg);
        resetMunawibPick();
        if (data.stay_on_scan) {
            holdCardUntilGone(qrCode);
            return;
        }
        if (scanner && typeof scanner.resetScanState === 'function') {
            scanner.resetScanState();
        }
        keepCameraReady();
    }

    function submitOffline(code) {
        inputOffline.value = code;
        var at = formOffline.querySelector('input[name="scan_client_at"]');
        if (!at) {
            at = document.createElement('input');
            at.type = 'hidden';
            at.name = 'scan_client_at';
            formOffline.appendChild(at);
        }
        at.value = new Date().toISOString();

        if (window.PondokOfflineSync && PondokOfflineSync.enqueuePresensiScan) {
            return PondokOfflineSync.enqueuePresensiScan(formOffline, {
                label: 'Scan: ' + String(code).slice(0, 24),
                url: formOffline.getAttribute('action') || '',
            }).then(function () {
                showFeedback('info', 'Absensi disimpan offline. Masuk portal membutuhkan koneksi internet.');
                if (scanner && typeof scanner.resetScanState === 'function') {
                    scanner.resetScanState();
                }
                keepCameraReady();
            });
        }

        showFeedback('warning', 'Tidak ada koneksi. Masuk portal membutuhkan internet.');
        if (scanner && typeof scanner.resetScanState === 'function') {
            scanner.resetScanState();
        }
        keepCameraReady();
        return Promise.resolve();
    }

    function submitSmart(body, qrCode) {
        return postSmart(body).then(function (data) {
            handleSmartResponse(data, qrCode);
        }).catch(function () {
            showFeedback('danger', 'Gagal memproses scan. Periksa koneksi lalu coba lagi.');
            holdCardUntilGone(qrCode);
        });
    }

    function clearLoginScanDecoderWatch() {
        if (loginScanDecoderWatchTimer) {
            clearTimeout(loginScanDecoderWatchTimer);
            loginScanDecoderWatchTimer = null;
        }
    }

    function resetLoginScanDecoderState() {
        loginScanDecoderMode = 'native';
        loginScanDecoderFallbackDone = false;
        clearLoginScanDecoderWatch();
    }

    function armLoginScanDecoderWatch() {
        clearLoginScanDecoderWatch();
        if (loginScanDecoderFallbackDone || loginScanDecoderMode !== 'native') {
            return;
        }
        loginScanDecoderWatchTimer = setTimeout(function () {
            loginScanDecoderWatchTimer = null;
            if (!scanner || !scanner.scanning || loginScanDecoderFallbackDone) {
                return;
            }
            loginScanDecoderFallbackDone = true;
            loginScanDecoderMode = 'js';
            showFeedback('info', 'Mode scan alternatif…');
            if (typeof scanner.restart === 'function') {
                scanner.restart().catch(function () {});
            }
        }, 8000);
    }

    function submitScan(code) {
        if (!code || isInflight(code)) {
            return Promise.resolve();
        }
        clearLoginScanDecoderWatch();
        markInflight(code);
        pendingQrCode = code;

        var finish = function () {
            clearInflight(code);
        };

        // QR undangan perangkat → redeem whitelist, jangan kirim sebagai absensi.
        if (window.PresensiScanDevice && typeof PresensiScanDevice.parseInviteCode === 'function'
            && PresensiScanDevice.parseInviteCode(code)) {
            if (!navigator.onLine) {
                showFeedback('warning', 'Daftar perangkat membutuhkan koneksi internet.');
                holdCardUntilGone(code);
                finish();
                return Promise.resolve();
            }
            showFeedback('info', 'Undangan perangkat terbaca, mendaftarkan HP…');
            PresensiScanDevice.tryRedeemInvite(code).then(function (res) {
                if (!res || !res.handled) {
                    return;
                }
                showFeedback(res.ok ? 'success' : 'warning', res.message || '');
                holdCardUntilGone(code);
            }).finally(finish);
            return Promise.resolve();
        }

        var work;
        if (!navigator.onLine) {
            work = submitOffline(code);
        } else {
            showFeedback('success', 'Kartu terbaca, memproses…');
            work = submitSmart({
                qr_code: code,
                scan_source: 'camera',
            }, code);
        }

        work.finally(finish);
        return Promise.resolve();
    }

    function submitMunawibPick() {
        if (!pendingQrCode || pendingMunawibId <= 0 || !munawibSelect) {
            return;
        }
        var kegiatanId = parseInt(munawibSelect.value, 10);
        if (!kegiatanId) {
            showFeedback('warning', 'Pilih jadwal terlebih dahulu.');
            return;
        }
        if (isInflight(pendingQrCode)) {
            return;
        }
        markInflight(pendingQrCode);
        submitSmart({
            action: 'munawib_pick_schedule',
            qr_code: pendingQrCode,
            kode_qr: pendingQrCode,
            munawib_id: pendingMunawibId,
            kegiatan_id: kegiatanId,
            scan_source: 'camera',
        }, pendingQrCode).finally(function () {
            clearInflight(pendingQrCode);
        });
    }

    if (munawibConfirm) {
        munawibConfirm.addEventListener('click', submitMunawibPick);
    }

    function loginScanQrBox(vw, vh) {
        var w = Math.max(1, vw || 0);
        var h = Math.max(1, vh || 0);
        var s = Math.floor(Math.min(w, h) * 0.88);
        s = Math.max(120, Math.min(300, s));
        return { width: s, height: s };
    }

    function loginScanBuildConfig() {
        return window.PresensiScanCamera.buildScanConfig({
            fps: 12,
            qrbox: loginScanQrBox,
            experimentalFeatures: {
                useBarCodeDetectorIfSupported: loginScanDecoderMode === 'native',
            },
        });
    }

    scanner = new window.PresensiScanCamera({
        readerId: 'login-scan-reader',
        statusEl: statusEl,
        errorPanel: document.getElementById('login-scan-error'),
        errorText: document.getElementById('login-scan-error-text'),
        cameraSelect: document.getElementById('login-scan-camera-select'),
        settingsPanel: document.getElementById('login-scan-settings'),
        btnFlip: document.getElementById('login-scan-flip'),
        btnRestart: document.getElementById('login-scan-restart'),
        btnSettings: document.getElementById('login-scan-settings-btn'),
        btnRetry: document.getElementById('login-scan-retry'),
        btnTorch: document.getElementById('login-scan-torch'),
        btnSuperFocus: document.getElementById('login-scan-super-focus'),
        startWrap: document.getElementById('login-scan-start-wrap'),
        startBtn: document.getElementById('btn-start-login-scan'),
        getScanConfig: loginScanBuildConfig,
        confirmHits: 1,
        deferStartOnMobile: true,
        cameraStorageKey: 'login_scan_camera_id',
        onCameraReady: armLoginScanDecoderWatch,
        onSubmit: submitScan,
    });
    scanner.init();

    var loginScanRestartBtn = document.getElementById('login-scan-restart');
    var loginScanRetryBtn = document.getElementById('login-scan-retry');
    if (loginScanRestartBtn) {
        loginScanRestartBtn.addEventListener('click', resetLoginScanDecoderState, true);
    }
    if (loginScanRetryBtn) {
        loginScanRetryBtn.addEventListener('click', resetLoginScanDecoderState, true);
    }

    var loginScanResizeTimer = null;
    function scheduleLoginScanRestart() {
        if (!scanner || !scanner.scanning) {
            return;
        }
        if (loginScanResizeTimer) {
            clearTimeout(loginScanResizeTimer);
        }
        loginScanResizeTimer = setTimeout(function () {
            loginScanResizeTimer = null;
            if (scanner && scanner.scanning && typeof scanner.restart === 'function') {
                scanner.restart().catch(function () {});
            }
        }, 300);
    }
    window.addEventListener('resize', scheduleLoginScanRestart);
    window.addEventListener('orientationchange', scheduleLoginScanRestart);
})();
