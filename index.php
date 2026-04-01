<?php
// Mencegah akses langsung ke API tanpa request handler yang benar, ini difokuskan pada UI
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laragon & Cloudflare Tunnel Manager</title>
    <!-- Modern Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Icon Font -->
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/style.css?v=<?= time() ?>">
</head>
<body>
    <div class="app-container">
        <!-- Sidebar Navigation -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <i class="ri-cloud-windy-line logo-icon"></i>
                <h2>Laragon<br><span>Tunnels</span></h2>
            </div>
            
            <ul class="nav-links">
                <li class="active" data-tab="dashboard">
                    <i class="ri-dashboard-line"></i> Dashboard
                </li>
            </ul>

            <div class="status-indicator" style="cursor: pointer;" id="btn-reconfigure" title="Konfigurasi Ulang">
                <div class="status-dot check-dot" id="cf-status-dot"></div>
                <span id="cf-status-text">Memeriksa Cloudflared...</span>
                <i class="ri-settings-4-line" style="margin-left:auto;"></i>
            </div>
        </nav>

        <!-- Main Content Area -->
        <main class="main-content">
            <!-- Dashboard Tab -->
            <section id="tab-dashboard" class="tab-pane active">
                <header class="page-header" style="display: flex; justify-content: space-between; align-items: flex-end;">
                    <div>
                        <h1>Dashboard</h1>
                        <p>Kelola pemetaan Virtual Host Laragon ke public internet.</p>
                    </div>
                    
                    <div class="master-control">
                        <div class="master-switch">
                            <span class="ms-label">Master Tunnel:</span>
                            <label class="switch">
                              <input type="checkbox" id="master-tunnel-toggle">
                              <span class="slider round"></span>
                            </label>
                            <span id="master-status" class="status-badge offline">OFFLINE</span>
                        </div>
                        <button class="btn btn-secondary" id="btn-autostart" style="margin-top: 0.8rem; width: 100%;">
                            <i class="ri-rocket-fill" style="color:var(--primary)"></i> Setup Auto-Start
                        </button>
                    </div>
                </header>

                <div class="card-grid" id="vhost-container">
                    <div class="loading-state">
                        <i class="ri-loader-4-line spin"></i> Memuat daftar Virtual Hosts...
                    </div>
                </div>
            </section>
        </main>
    </div>

    <!-- Setup Wizard Overlay -->
    <div class="wizard-overlay" id="setup-wizard">
        <div class="wizard-container">
            <div class="wizard-header">
                <h2><i class="ri-rocket-2-line" style="color:var(--primary)"></i> Setup Cloudflare Tunnel</h2>
                <div class="wizard-progress">
                    <div class="progress-bar" id="wizard-progress-bar"></div>
                </div>
            </div>

            <div class="wizard-body">
                <!-- Step 1: Install -->
                <div class="wizard-step active" id="step-1">
                    <h3>Langkah 1: Instalasi Cloudflared</h3>
                    <p>Sistem tidak mendeteksi <code>cloudflared</code> di komputer ini. Silakan unduh dan letakkan di folder instalasi Anda.</p>
                    <div class="info-box">
                        <ol style="margin-left: 1rem; margin-top: 0.5rem; display: flex; flex-direction: column; gap: 0.5rem;">
                            <li>Unduh file eksekusi Windows: <a href="https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe" target="_blank" class="text-primary">cloudflared-windows-amd64.exe</a></li>
                            <li>Ubah namanya menjadi <code>cloudflared.exe</code></li>
                            <li>Pindahkan file tersebut ke direktori seperti <code>C:\laragon\bin\cloudflared\</code> (buat foldernya jika belum ada).</li>
                        </ol>
                    </div>
                    <div class="input-group" style="margin-top: 1.5rem; max-width: 100%;">
                        <input type="text" id="wizard-cf-path" placeholder="Masukkan Path (contoh: C:\laragon\bin\cloudflared)">
                        <button class="btn btn-secondary" id="btn-check-path">Cek Path</button>
                    </div>
                    <small id="path-check-result" style="display:block; margin-top: 0.5rem;"></small>
                </div>

                <!-- Step 2: Login -->
                <div class="wizard-step" id="step-2">
                    <h3>Langkah 2: Otorisasi Akun</h3>
                    <p>Sekarang, tautkan komputer ini dengan akun Cloudflare Anda agar dapat mengelola domain publik milik Anda sendiri.</p>
                    <div class="info-box" style="text-align: center; padding: 2rem;">
                        <i class="ri-shield-keyhole-line" style="font-size: 3rem; color: var(--text-muted); margin-bottom: 1rem; display: block;"></i>
                        <button class="btn btn-primary" id="wizard-btn-login" style="margin: 0 auto;">
                            <i class="ri-login-circle-line"></i> Buka Terminal Otorisasi
                        </button>
                        <small style="display: block; margin-top: 1rem; color: var(--text-muted);">Sebuah jendela hitam akan terbuka. Ikuti tautan di dalamnya untuk login via browser.</small>
                    </div>
                </div>

                <!-- Step 3: Configure -->
                <div class="wizard-step" id="step-3">
                    <h3>Langkah 3: Konfigurasi Akhir</h3>
                    <p>Beri nama *Tunnel* penampung untuk komputer ini. Biasanya satu komputer hanya butuh 1 nama Tunnel.</p>
                    <div class="form-group" style="margin-top: 1.5rem;">
                        <label>Nama Tunnel (Hanya huruf, angka, dan strip)</label>
                        <input type="text" id="wizard-tunnel-name" value="laragon-tunnel" style="width: 100%; max-width: 400px; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); padding: 0.8rem; border-radius: 8px; color: #fff;">
                    </div>
                </div>
            </div>

            <div class="wizard-footer">
                <button class="btn btn-secondary" id="wizard-prev" style="display:none;">Kembali</button>
                <button class="btn btn-primary" id="wizard-next">Selanjutnya</button>
            </div>
        </div>
    </div>

    <!-- Modal for Custom Domain Mapping -->
    <div class="modal" id="mapping-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Tambah Custom Domain</h3>
                <button class="close-btn" id="close-modal"><i class="ri-close-line"></i></button>
            </div>
            <div class="modal-body">
                <form id="mapping-form">
                    <input type="hidden" id="mapping-local-host">
                    <div class="form-group">
                        <label>Lokal Host (Laragon)</label>
                        <input type="text" id="display-local-host" disabled class="disabled-input">
                    </div>
                    <div class="form-group">
                        <label>Public Domain Anda</label>
                        <input type="text" id="mapping-public-domain" placeholder="contoh: app.domain-saya.com" required>
                        <small>Pastikan nama domain ini sudah ditambahkan di akun Cloudflare Anda.</small>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" id="cancel-mapping">Batal</button>
                <button class="btn btn-primary" id="save-mapping">Simpan Domain</button>
            </div>
        </div>
    </div>

    <script src="assets/script.js?v=<?= time() ?>"></script>
</body>
</html>
