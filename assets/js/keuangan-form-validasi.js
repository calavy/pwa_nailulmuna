/**
 * Validasi formulir kas sebelum submit — tampilkan keterangan kesalahan di layar.
 */
(function () {
    'use strict';

    function parseRp(val) {
        var s = String(val || '').replace(/[^\d]/g, '');
        return s === '' ? 0 : parseInt(s, 10);
    }

    function ensureAlertBox(form) {
        var box = form.querySelector('.keuangan-validasi-alert');
        if (box) {
            return box;
        }
        box = document.createElement('div');
        box.className = 'alert alert-danger d-none keuangan-validasi-alert mb-3';
        box.setAttribute('role', 'alert');
        box.innerHTML = '<strong><i class="fa-solid fa-circle-xmark me-1"></i> Tidak dapat disimpan:</strong> <span class="keuangan-validasi-teks"></span>';
        form.insertBefore(box, form.firstChild);
        return box;
    }

    function showError(form, message) {
        var box = ensureAlertBox(form);
        var teks = box.querySelector('.keuangan-validasi-teks');
        if (teks) {
            teks.textContent = message;
        }
        box.classList.remove('d-none');
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function clearError(form) {
        var box = form.querySelector('.keuangan-validasi-alert');
        if (box) {
            box.classList.add('d-none');
        }
    }

    function akunInvalid(form) {
        var sel = form.querySelector('[name="akun_id"]');
        if (!sel) {
            return null;
        }
        var v = parseInt(String(sel.value || '0'), 10);
        if (!v || v <= 0) {
            return 'Akun kas/bank wajib dipilih. Tanpa akun, uang tidak masuk saldo fisik dan rekap kas tidak selaras.';
        }
        return null;
    }

    function transferInvalid(form) {
        var metode = form.querySelector('[name="metode_bayar"], [name="metode_keluar"]');
        var ref = form.querySelector('[name="no_referensi"], [name="no_bukti"]');
        if (!metode || !ref) {
            return null;
        }
        var m = String(metode.value || '').toUpperCase();
        if (m === 'TRANSFER' && String(ref.value || '').trim() === '') {
            return 'Metode transfer wajib diisi nomor referensi/bukti transfer.';
        }
        return null;
    }

    function nominalInvalid(form, fieldNames) {
        for (var i = 0; i < fieldNames.length; i++) {
            var el = form.querySelector('[name="' + fieldNames[i] + '"]');
            if (!el) {
                continue;
            }
            if (parseRp(el.value) <= 0) {
                return 'Nominal harus lebih dari nol.';
            }
        }
        return null;
    }

    function sipnaInvalid(form) {
        if (form.getAttribute('data-sipna-wajib') !== '1') {
            return null;
        }
        var pos = form.querySelector('[name="pos_kode"]');
        if (pos && String(pos.value || '').trim() === '') {
            return 'Pos wajib dipilih.';
        }
        if (form.getAttribute('data-sipna-pinjaman') === '1') {
            var dari = form.querySelector('[name="pos_dari"]');
            var ke = form.querySelector('[name="pos_ke"]');
            if (!dari || String(dari.value || '').trim() === '') {
                return 'Pos pemberi wajib dipilih.';
            }
            if (!ke || String(ke.value || '').trim() === '') {
                return 'Pos penerima wajib dipilih.';
            }
            if (String(dari.value) === String(ke.value)) {
                return 'Pos pemberi dan penerima harus berbeda.';
            }
        }
        var tgl = form.querySelector('[name="tanggal"]');
        if (tgl) {
            var ymd = String(tgl.value || '').trim();
            if (!/^\d{4}-\d{2}-\d{2}$/.test(ymd) || parseInt(ymd.slice(0, 4), 10) < 2020) {
                return 'Tanggal wajib diisi (tahun ≥ 2020).';
            }
            var today = new Date();
            var todayStr =
                today.getFullYear() +
                '-' +
                String(today.getMonth() + 1).padStart(2, '0') +
                '-' +
                String(today.getDate()).padStart(2, '0');
            if (ymd > todayStr) {
                return 'Tanggal transaksi tidak boleh di masa depan.';
            }
        }
        var bukti = form.querySelector('[name="no_bukti"]');
        if (bukti && String(bukti.value || '').trim() === '') {
            return 'Nomor bukti wajib diisi.';
        }
        return null;
    }

    function ensureIdempotencyKey(form) {
        var input = form.querySelector('input[name="idempotency_key"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'idempotency_key';
            form.appendChild(input);
        }
        if (!input.value) {
            if (typeof crypto !== 'undefined' && crypto.randomUUID) {
                input.value = crypto.randomUUID();
            } else {
                input.value = String(Date.now()) + '-' + String(Math.random()).slice(2, 12);
            }
        }
        return input;
    }

    function lockSubmit(form) {
        if (form.getAttribute('data-submitting') === '1') {
            return false;
        }
        form.setAttribute('data-submitting', '1');
        ensureIdempotencyKey(form);
        form.querySelectorAll('[type="submit"], button:not([type="button"])').forEach(function (btn) {
            if (btn.type === 'button' || btn.getAttribute('data-bs-dismiss') === 'modal') {
                return;
            }
            btn.disabled = true;
            if (btn.tagName === 'BUTTON') {
                btn.dataset.keuanganSubmitLabel = btn.innerHTML;
                btn.innerHTML =
                    '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan…';
            }
        });
        return true;
    }

    window.keuanganFormValidasi = {
        showError: showError,
        clearError: clearError,
        parseRp: parseRp,
        lockSubmit: lockSubmit,
        bind: function (form, rules) {
            if (!form) {
                return;
            }
            rules = rules || {};
            form.addEventListener('submit', function (ev) {
                if (form.getAttribute('data-submitting') === '1') {
                    ev.preventDefault();
                    return;
                }
                clearError(form);
                var err = null;
                if (rules.cekAkun !== false) {
                    err = akunInvalid(form);
                }
                if (!err && rules.cekTransfer !== false) {
                    err = transferInvalid(form);
                }
                if (!err && rules.nominalFields && rules.nominalFields.length) {
                    err = nominalInvalid(form, rules.nominalFields);
                }
                if (!err) {
                    err = sipnaInvalid(form);
                }
                if (!err && typeof rules.extra === 'function') {
                    err = rules.extra(form);
                }
                if (err) {
                    ev.preventDefault();
                    showError(form, err);
                    return;
                }
                lockSubmit(form);
            });
            form.querySelectorAll('[name="akun_id"], [name="metode_bayar"], [name="metode_keluar"], [name="no_referensi"], [name="no_bukti"]').forEach(function (el) {
                el.addEventListener('change', function () {
                    clearError(form);
                });
            });
        },
    };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form[data-keuangan-validasi]').forEach(function (form) {
            var nominal = (form.getAttribute('data-keuangan-nominal') || '').split(',').filter(Boolean);
            var cekAkun = form.getAttribute('data-keuangan-cek-akun') !== '0';
            window.keuanganFormValidasi.bind(form, {
                cekAkun: cekAkun,
                nominalFields: nominal,
            });
        });
    });
})();
