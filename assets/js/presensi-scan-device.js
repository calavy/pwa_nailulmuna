/**
 * Token perangkat scan absensi (localStorage).
 * Dipakai Multi Scan, scan petugas, daftar_perangkat, offline-sync.
 */
(function (global) {
    'use strict';

    var STORAGE_KEY = 'pwa_scan_device_token';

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

    global.PresensiScanDevice = {
        STORAGE_KEY: STORAGE_KEY,
        getToken: getToken,
        setToken: setToken,
        clearToken: clearToken,
        attachToBody: attachToBody,
        attachToFormData: attachToFormData,
        attachToFields: attachToFields,
    };
})(window);
