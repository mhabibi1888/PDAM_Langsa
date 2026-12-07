/**
 * Main JavaScript
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */

'use strict';

// ─── Auto-hide Flash Messages ──────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const alerts = document.querySelectorAll('.alert-dismissible[data-auto-hide]');
    alerts.forEach(function (el) {
        setTimeout(function () {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(el);
            bsAlert.close();
        }, 5000);
    });
});

// ─── Confirm Delete ────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            const msg = el.dataset.confirm || 'Apakah Anda yakin?';
            if (!confirm(msg)) {
                e.preventDefault();
                return false;
            }
        });
    });
});

// ─── Sidebar Toggle (Mobile) with Overlay ──────────
document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar   = document.getElementById('sidebar');
    const overlay   = document.getElementById('sidebarOverlay');

    if (toggleBtn && sidebar) {
        // Toggle sidebar open/close
        toggleBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            sidebar.classList.toggle('sidebar-mobile-open');
            if (overlay) {
                overlay.classList.toggle('active');
            }
        });

        // Close sidebar when clicking overlay
        if (overlay) {
            overlay.addEventListener('click', function () {
                sidebar.classList.remove('sidebar-mobile-open');
                overlay.classList.remove('active');
            });
        }

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function (e) {
            if (window.innerWidth < 993 && sidebar.classList.contains('sidebar-mobile-open')) {
                if (!sidebar.contains(e.target) && e.target !== toggleBtn && !toggleBtn.contains(e.target)) {
                    sidebar.classList.remove('sidebar-mobile-open');
                    if (overlay) {
                        overlay.classList.remove('active');
                    }
                }
            }
        });

        // Close sidebar on Escape key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && sidebar.classList.contains('sidebar-mobile-open')) {
                sidebar.classList.remove('sidebar-mobile-open');
                if (overlay) {
                    overlay.classList.remove('active');
                }
            }
        });

        // Reset sidebar state on window resize
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 993) {
                sidebar.classList.remove('sidebar-mobile-open');
                if (overlay) {
                    overlay.classList.remove('active');
                }
            }
        });
    }
});

// ─── Back to Top Button ────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const backToTop = document.getElementById('backToTop');
    if (!backToTop) return;

    // Show/hide based on scroll position
    var scrollTarget = document.getElementById('content') || window;
    var scrollEl = scrollTarget === window ? document.documentElement : scrollTarget;

    function checkScroll() {
        var scrollPos = scrollTarget === window ? window.scrollY : scrollTarget.scrollTop;
        if (scrollPos > 300) {
            backToTop.classList.add('visible');
        } else {
            backToTop.classList.remove('visible');
        }
    }

    if (scrollTarget === window) {
        window.addEventListener('scroll', checkScroll, { passive: true });
    } else {
        scrollTarget.addEventListener('scroll', checkScroll, { passive: true });
    }

    // Scroll to top on click
    backToTop.addEventListener('click', function () {
        if (scrollTarget === window) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
            scrollTarget.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });

    checkScroll();
});

// ─── Table Row Click ──────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-href]').forEach(function (el) {
        el.style.cursor = 'pointer';
        el.addEventListener('click', function () {
            window.location.href = el.dataset.href;
        });
    });
});

// ─── Auto-calculate Pemakaian ──────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const meterLalu = document.getElementById('meter_lalu');
    const meterKini = document.getElementById('meter_kini');
    const pemakaianEl = document.getElementById('pemakaian_display');

    if (meterLalu && meterKini && pemakaianEl) {
        function calcPemakaian() {
            const lalu = parseFloat(meterLalu.value) || 0;
            const kini = parseFloat(meterKini.value) || 0;
            const diff = kini - lalu;

            pemakaianEl.textContent = diff.toFixed(2) + ' m³';

            const warningEl = document.getElementById('meter_warning');
            if (warningEl) {
                if (diff < 0) {
                    warningEl.textContent = '⚠️ Angka meter saat ini tidak boleh lebih kecil dari meter sebelumnya.';
                    warningEl.className   = 'form-text text-danger';
                } else if (diff > 100) {
                    warningEl.textContent = '⚠️ Pemakaian sangat tinggi (' + diff.toFixed(2) + ' m³). Perlu diperiksa.';
                    warningEl.className   = 'form-text text-warning';
                } else {
                    warningEl.textContent = '';
                }
            }
        }

        meterKini.addEventListener('input', calcPemakaian);
        meterLalu.addEventListener('input', calcPemakaian);
        calcPemakaian();
    }
});

// ─── Auto-populate meter lalu ──────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const pelangganSelect = document.getElementById('pelanggan_id');
    const periodebulan    = document.getElementById('periode_bulan');
    const periodetahun    = document.getElementById('periode_tahun');
    const meterLalu       = document.getElementById('meter_lalu');

    if (pelangganSelect && periodebulan && periodetahun && meterLalu) {
        function fetchMeterLalu() {
            const pid   = pelangganSelect.value;
            const bulan = periodebulan.value;
            const tahun = periodetahun.value;

            if (!pid || !bulan || !tahun) return;

            fetch(BASE_URL + '/meter/ajax_meter_lalu.php?pelanggan_id=' + pid + '&bulan=' + bulan + '&tahun=' + tahun)
                .then(r => r.json())
                .then(data => {
                    if (data.meter_kini !== undefined) {
                        meterLalu.value = data.meter_kini;
                        const evt = new Event('input');
                        meterLalu.dispatchEvent(evt);
                    }
                })
                .catch(() => {});
        }

        pelangganSelect.addEventListener('change', fetchMeterLalu);
        periodebulan.addEventListener('change', fetchMeterLalu);
        periodetahun.addEventListener('change', fetchMeterLalu);
    }
});

// ─── Tagihan Preview Calculation ──────────────────
document.addEventListener('DOMContentLoaded', function () {
    const pemakaianInput = document.getElementById('pemakaian_input');
    const previewEl      = document.getElementById('tagihan_preview');

    if (pemakaianInput && previewEl) {
        pemakaianInput.addEventListener('input', function () {
            const val = parseFloat(this.value) || 0;
            // Preview calculation is done server-side via form submit
            // This is just a visual indicator
            previewEl.textContent = val.toFixed(2) + ' m³';
        });
    }
});

// ─── Print Helper ──────────────────────────────────
function printArea(areaId) {
    const el = document.getElementById(areaId);
    if (!el) return;
    const content = el.innerHTML;
    const win     = window.open('', '_blank');
    win.document.write(
        '<!DOCTYPE html><html lang="id"><head>' +
        '<meta charset="UTF-8">' +
        '<title>Cetak</title>' +
        '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">' +
        '<style>body{font-size:12px;} @media print{.no-print{display:none}}</style>' +
        '</head><body class="p-3">' + content + '</body></html>'
    );
    win.document.close();
    win.focus();
    setTimeout(function () { win.print(); }, 500);
}

// ─── Tooltip Initialization ────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    var tooltipList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipList.forEach(function (el) {
        new bootstrap.Tooltip(el);
    });
});

// ─── Active Nav Link Highlight ─────────────────────
document.addEventListener('DOMContentLoaded', function () {
    // Add subtle animation to sidebar nav links
    document.querySelectorAll('.sidebar-nav .nav-link').forEach(function (link) {
        link.addEventListener('mouseenter', function () {
            this.style.transform = 'translateX(4px)';
        });
        link.addEventListener('mouseleave', function () {
            this.style.transform = 'translateX(0)';
        });
    });
});

// ─── Real-time Clock in Navbar ─────────────────────
document.addEventListener('DOMContentLoaded', function () {
    var clockEl = document.getElementById('navbarClock');
    if (!clockEl) return;

    function updateClock() {
        var now = new Date();
        var options = { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' };
        clockEl.textContent = now.toLocaleDateString('id-ID', options);
    }

    updateClock();
    setInterval(updateClock, 30000); // Update every 30 seconds
});

// ─── Global BASE_URL (set by PHP) ─────────────────
// BASE_URL is echoed by PHP in each page's <head>
