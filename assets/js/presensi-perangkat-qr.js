(function () {
    function namaFileAman(teks) {
        var bersih = String(teks || '')
            .trim()
            .replace(/[\\/:*?"<>|]+/g, '_')
            .replace(/\s+/g, '_')
            .replace(/_+/g, '_')
            .replace(/^_+|_+$/g, '');
        return bersih !== '' ? bersih : 'perangkat';
    }

    function tungguQr(box) {
        return new Promise(function (resolve, reject) {
            var mulai = Date.now();
            (function cek() {
                var canvas = box.querySelector('canvas');
                var img = box.querySelector('img');
                if (canvas && canvas.width > 0) {
                    resolve(canvas);
                    return;
                }
                if (img && img.complete && img.naturalWidth > 0) {
                    resolve(img);
                    return;
                }
                if (Date.now() - mulai > 4000) {
                    reject(new Error('QR belum siap.'));
                    return;
                }
                setTimeout(cek, 40);
            })();
        });
    }

    function gambarQr(payload) {
        return new Promise(function (resolve, reject) {
            if (typeof QRCode === 'undefined') {
                reject(new Error('Pustaka QR belum dimuat.'));
                return;
            }
            var box = document.createElement('div');
            box.style.position = 'fixed';
            box.style.left = '-9999px';
            box.style.top = '0';
            document.body.appendChild(box);
            try {
                new QRCode(box, {
                    text: payload,
                    width: 512,
                    height: 512,
                    correctLevel: QRCode.CorrectLevel.M
                });
            } catch (err) {
                box.remove();
                reject(err);
                return;
            }
            tungguQr(box).then(function (sumber) {
                resolve({ box: box, sumber: sumber });
            }).catch(function (err) {
                box.remove();
                reject(err);
            });
        });
    }

    function unduhPng(payload, label, namaFile) {
        return gambarQr(payload).then(function (hasil) {
            var qrSize = 512;
            var pad = 36;
            var textH = 72;
            var canvas = document.createElement('canvas');
            canvas.width = qrSize + pad * 2;
            canvas.height = qrSize + pad * 2 + textH;
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(hasil.sumber, pad, pad, qrSize, qrSize);
            ctx.fillStyle = '#000000';
            ctx.font = '600 28px Arial, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            var teks = String(label || '').trim() || 'Perangkat scan';
            ctx.fillText(teks, canvas.width / 2, qrSize + pad + textH / 2, canvas.width - pad * 2);
            hasil.box.remove();
            return new Promise(function (resolve, reject) {
                canvas.toBlob(function (blob) {
                    if (!blob) {
                        reject(new Error('Gagal membuat PNG.'));
                        return;
                    }
                    var a = document.createElement('a');
                    a.href = URL.createObjectURL(blob);
                    a.download = 'qr_whitelist_' + namaFileAman(namaFile) + '.png';
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
                    resolve();
                }, 'image/png');
            });
        });
    }

    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('.js-unduh-qr-whitelist');
        if (!btn) return;
        ev.preventDefault();
        var jenis = btn.getAttribute('data-jenis') || '';
        var id = btn.getAttribute('data-id') || '';
        var url = btn.getAttribute('data-url') || '';
        if (!jenis || !id || !url) return;
        btn.disabled = true;
        fetch(url + '?jenis=' + encodeURIComponent(jenis) + '&id=' + encodeURIComponent(id), {
            credentials: 'same-origin',
            cache: 'no-store'
        }).then(function (res) {
            return res.json().then(function (data) {
                if (!res.ok || !data || !data.ok) {
                    throw new Error((data && data.pesan) || 'Gagal mengambil data QR.');
                }
                return data;
            });
        }).then(function (data) {
            return unduhPng(String(data.payload || ''), String(data.label || ''), String(data.nama_file || data.label || ''));
        }).catch(function (err) {
            window.alert(err && err.message ? err.message : 'Gagal mengunduh QR.');
        }).finally(function () {
            btn.disabled = false;
        });
    });
})();
