/**
 * Token perangkat scan absensi (localStorage).
 * Dipakai Multi Scan, scan petugas, daftar_perangkat, offline-sync.
 */
(function (global) {
    'use strict';

    var STORAGE_KEY = 'pwa_scan_device_token';
    var KODE_RE = /^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/;

    function getToken() {
        try {
            var v = global.localStorage.getItem(STORAGE_KEY);
            return v ? String(v).trim() : '';
        } catch (e) {
            return '';
        }
    }

    function setToken(token) {
        token = String(token || '').trim();
        if (!token) {
            return;
        }
        try {
            global.localStorage.setItem(STORAGE_KEY, token);
        } catch (e) { /* ignore */ }
    }

    function clearToken() {
        try {
            global.localStorage.removeItem(STORAGE_KEY);
        } catch (e) { /* ignore */ }
    }

    /** Sisipkan device_token ke object body JSON. */
    function attachToBody(body) {
        body = body || {};
        var t = getToken();
        if (t) {
            body.device_token = t;
        }
        return body;
    }

    /** Sisipkan ke FormData. */
    function attachToFormData(fd) {
        var t = getToken();
        if (t && fd && typeof fd.append === 'function') {
            var already = false;
            try {
                already = typeof fd.has === 'function' && fd.has('device_token');
            } catch (e) {
                already = false;
            }
            if (!already) {
                fd.append('device_token', t);
            }
        }
        return fd;
    }

    /** Sisipkan ke fields antrian offline. */
    function attachToFields(fields) {
        fields = fields || {};
        var t = getToken();
        if (t && !fields.device_token) {
            fields.device_token = t;
        }
        return fields;
    }

    /**
     * Ambil kode undangan dari teks QR (URL daftar_perangkat.php?kode=… atau XXXX-XXXX-XXXX).
     * @return {string}
     */
    function parseInviteCode(teks) {
        teks = String(teks || '').trim();
        if (!teks) {
            return '';
        }
        var lower = teks.toLowerCase();
        var looksUrl = lower.indexOf('daftar_perangkat.php') !== -1
            || /[?&]kode=/i.test(teks)
            || /^https?:\/\//i.test(teks);
        if (looksUrl) {
            var kode = '';
            try {
                var u = new URL(teks, global.location && global.location.href ? global.location.href : undefined);
                kode = String(u.searchParams.get('kode') || '').trim().toUpperCase();
            } catch (e) {
                var m = teks.match(/[?&]kode=([^&\s#]+)/i);
                if (m) {
                    try {
                        kode = decodeURIComponent(m[1]).trim().toUpperCase();
                    } catch (e2) {
                        kode = String(m[1] || '').trim().toUpperCase();
                    }
                }
            }
            if (KODE_RE.test(kode)) {
                return kode;
            }
            if (lower.indexOf('daftar_perangkat.php') !== -1) {
                return '';
            }
        }
        var plain = teks.replace(/\s+/g, '').toUpperCase();
        return KODE_RE.test(plain) ? plain : '';
    }

    function redeemUrl() {
        var el = global.document && global.document.getElementById('presensi-scan-device-redeem-url');
        if (el && el.value) {
            return String(el.value);
        }
        var base = String(global.PONDOK_APP_BASE || '').replace(/\/$/, '');
        return base + '/api/presensi/daftar_perangkat_redeem.php';
    }

    /**
     * Jika teks QR undangan perangkat: redeem + setToken.
     * @return {Promise<{handled:boolean, ok?:boolean, message?:string, token?:string}>}
     */
    function tryRedeemInvite(teks) {
        var kode = parseInviteCode(teks);
        if (!kode) {
            return Promise.resolve({ handled: false });
        }
        return fetch(redeemUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ kode: kode, qr_text: String(teks || '') }),
        }).then(function (res) {
            return res.json().catch(function () {
                return { ok: false, message: 'Respons undangan perangkat tidak valid.' };
            });
        }).then(function (data) {
            data = data || {};
            if (data.ok && data.token) {
                setToken(data.token);
            }
            return {
                handled: true,
                ok: !!data.ok,
                message: data.message || data.pesan || (data.ok
                    ? 'Perangkat HP berhasil didaftarkan sebagai whitelist!'
                    : 'Gagal mendaftarkan perangkat.'),
                token: data.token || '',
                label: data.label || '',
            };
        }).catch(function () {
            return {
                handled: true,
                ok: false,
                message: 'Gagal mendaftarkan perangkat. Periksa koneksi lalu scan ulang QR undangan.',
            };
        });
    }

    global.PresensiScanDevice = {
        STORAGE_KEY: STORAGE_KEY,
        getToken: getToken,
        setToken: setToken,
        clearToken: clearToken,
        attachToBody: attachToBody,
        attachToFormData: attachToFormData,
        attachToFields: attachToFields,
        parseInviteCode: parseInviteCode,
        tryRedeemInvite: tryRedeemInvite,
    };
})(window);
