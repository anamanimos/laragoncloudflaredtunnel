document.addEventListener('DOMContentLoaded', () => {
    // State management
    const state = {
        vhosts: [],
        mappings: {},
        isMasterRunning: false,
        settings: { tunnel_name: 'laragon-tunnel', cloudflared_path: '' },
        status: 'checking'
    };

    // Elements
    const navLinks = document.querySelectorAll('.nav-links li');
    const tabPanes = document.querySelectorAll('.tab-pane');
    const vhostContainer = document.getElementById('vhost-container');
    const cfStatusText = document.getElementById('cf-status-text');
    const cfStatusDot = document.getElementById('cf-status-dot');
    const btnReconfigure = document.getElementById('btn-reconfigure');
    
    // Master Tunnel Elements
    const masterToggle = document.getElementById('master-tunnel-toggle');
    const masterStatus = document.getElementById('master-status');
    const btnAutostart = document.getElementById('btn-autostart');

    // Wizard elements
    const wizardOverlay = document.getElementById('setup-wizard');
    const wizardSteps = document.querySelectorAll('.wizard-step');
    const progressBar = document.getElementById('wizard-progress-bar');
    const btnNext = document.getElementById('wizard-next');
    const btnPrev = document.getElementById('wizard-prev');
    const wizardInputPath = document.getElementById('wizard-cf-path');
    const btnCheckPath = document.getElementById('btn-check-path');
    const pathCheckResult = document.getElementById('path-check-result');
    const btnLoginCf = document.getElementById('wizard-btn-login');
    const inputTunnelName = document.getElementById('wizard-tunnel-name');
    
    let currentStep = 1;
    const totalSteps = 3;

    // Modal elements
    const modal = document.getElementById('mapping-modal');
    const btnCloseModal = document.getElementById('close-modal');
    const btnCancelMapping = document.getElementById('cancel-mapping');
    const formMapping = document.getElementById('mapping-form');
    const btnSaveMapping = document.getElementById('save-mapping');
    
    // Tab switching logic
    navLinks.forEach(link => {
        link.addEventListener('click', () => {
            navLinks.forEach(l => l.classList.remove('active'));
            tabPanes.forEach(t => t.classList.remove('active'));
            
            link.classList.add('active');
            const targetTab = `tab-${link.dataset.tab}`;
            document.getElementById(targetTab).classList.add('active');
        });
    });

    // API calls
    async function api(action, options = {}) {
        try {
            const url = `api.php?action=${action}`;
            const res = await fetch(url, options);
            const data = await res.json();
            if (!data.success) {
                console.error(`API Error on ${action}:`, data.message);
                // Can integrate toast notification here
            }
            return data;
        } catch (err) {
            console.error(`API Exception on ${action}:`, err);
            return { success: false, message: 'Server error' };
        }
    }

    // Load initial data
    async function checkStatus() {
        const res = await api('check_install');
        if (res.success && res.installed) {
            cfStatusText.textContent = 'Cloudflared Siap';
            cfStatusDot.className = 'status-dot online';
            state.status = 'installed';
            await loadSettings();
            await loadDashboard();
        } else {
            cfStatusText.textContent = 'Tidak Ditemukan / Setup';
            cfStatusDot.className = 'status-dot offline';
            openWizard();
        }
    }

    async function loadSettings() {
        const res = await api('get_settings');
        if (res.success && res.settings) {
            state.settings = { ...state.settings, ...res.settings };
            state.mappings = res.mappings || {};
            
            // Populate wizard just in case
            if(state.settings.tunnel_name) inputTunnelName.value = state.settings.tunnel_name;
            if(state.settings.cloudflared_path) wizardInputPath.value = state.settings.cloudflared_path;
        }
    }

    async function loadDashboard() {
        const res = await api('get_vhosts');
        if (res.success) {
            state.vhosts = res.vhosts;
            
            // Cek Master Tunnel
            const runRes = await api('get_master_status');
            if (runRes.success) {
                state.isMasterRunning = runRes.running;
                updateMasterUI();
            }
            renderVhosts();
        }
    }

    function updateMasterUI() {
        masterToggle.checked = state.isMasterRunning;
        if (state.isMasterRunning) {
            masterStatus.textContent = 'ONLINE';
            masterStatus.className = 'status-badge online';
        } else {
            masterStatus.textContent = 'OFFLINE';
            masterStatus.className = 'status-badge offline';
        }
    }

    // Toggle Master Tunnel
    masterToggle.addEventListener('change', async (e) => {
        const isTurningOn = e.target.checked;
        masterToggle.disabled = true;
        masterStatus.textContent = isTurningOn ? 'STARTING...' : 'STOPPING...';

        const formData = new FormData();
        formData.append('action_type', isTurningOn ? 'start' : 'stop');

        const res = await api('toggle_master_tunnel', { method: 'POST', body: formData });
        
        masterToggle.disabled = false;
        if (!res.success) {
            alert('Gagal: ' + res.message);
            // Revert state visually
            masterToggle.checked = !isTurningOn;
            updateMasterUI();
        } else {
            state.isMasterRunning = isTurningOn;
            updateMasterUI();
            renderVhosts(); // Refresh cards to show ON/OFF
        }
    });

    btnAutostart.addEventListener('click', async () => {
        const res = await api('create_autostart');
        if (res.success) {
            alert("Berhasil! Shortcut Startup telah ditambahkan ke komputer Anda. Master Tunnel akan otomatis menyala setiap komputer dihidupkan.");
        } else {
            alert("Gagal membuat auto-start: " + (res.message || 'Error tidak diketahui'));
        }
    });

    // Modal Operations
    function openMappingModal(localHost) {
        document.getElementById('mapping-local-host').value = localHost;
        document.getElementById('display-local-host').value = localHost;
        
        // Cek jika sudah pernah diset
        const existingMap = state.mappings[localHost] || '';
        document.getElementById('mapping-public-domain').value = existingMap;
        
        modal.classList.add('open');
    }

    function closeModal() {
        modal.classList.remove('open');
    }

    btnCloseModal.addEventListener('click', closeModal);
    btnCancelMapping.addEventListener('click', closeModal);

    btnSaveMapping.addEventListener('click', async (e) => {
        e.preventDefault();
        const localHost = document.getElementById('mapping-local-host').value;
        const publicDomain = document.getElementById('mapping-public-domain').value.trim();
        
        if (!publicDomain) {
            alert("Harap masukkan public domain!");
            return;
        }

        const oldText = btnSaveMapping.textContent;
        btnSaveMapping.textContent = 'Menyimpan...';
        btnSaveMapping.disabled = true;

        const formData = new FormData();
        formData.append('local_host', localHost);
        formData.append('public_domain', publicDomain);

        const res = await api('save_mapping', {
            method: 'POST',
            body: formData
        });

        if (res.success) {
            state.mappings[localHost] = publicDomain;
            closeModal();
            renderVhosts();
            
            // Otomatis restart master tunnel jika sedang menyala agar membaca domain baru
            if (state.isMasterRunning) {
                const fd = new FormData(); fd.append('action_type', 'start');
                api('toggle_master_tunnel', { method: 'POST', body: fd });
            }
        } else {
            alert("Gagal menyimpan mapping: " + res.message);
        }

        btnSaveMapping.textContent = oldText;
        btnSaveMapping.disabled = false;
    });

    // Render HTML
    function renderVhosts() {
        if (state.vhosts.length === 0) {
            vhostContainer.innerHTML = '<div class="loading-state">Tidak ada folder project (.test) ditemukan di dalam Laragon www.</div>';
            return;
        }

        vhostContainer.innerHTML = '';
        state.vhosts.forEach(vhost => {
            const mappedDomain = state.mappings[vhost] || 'Belum dipetakan';
            const isMapped = !!state.mappings[vhost];
            
            // Asumsi jika master menyala dan maping ada, maka dia running
            const isRunning = isMapped && state.isMasterRunning;

            const card = document.createElement('div');
            card.className = `host-card ${isRunning ? 'running' : ''}`;
            
            card.innerHTML = `
                <div class="host-header">
                    <div class="host-title">
                        <i class="ri-folder-zip-line"></i> ${vhost}
                    </div>
                    ${isMapped ? `<span class="host-badge">${isRunning ? 'AKTIF ONLINE' : 'TERDAFTAR'}</span>` : ''}
                </div>
                
                <div class="host-urls">
                    <div class="url-row">
                        <i class="ri-macbook-line"></i>
                        <a href="http://${vhost}" target="_blank">http://${vhost}</a>
                    </div>
                    <div class="url-row">
                        <i class="ri-earth-line"></i>
                        ${isMapped 
                            ? `<a href="https://${mappedDomain}" target="_blank" class="public-url">https://${mappedDomain}</a>` 
                            : `<span style="color: var(--text-muted); font-style: italic;">Belum dipetakan</span>`
                        }
                    </div>
                </div>

                <div class="host-actions">
                    <button class="btn btn-secondary btn-icon-only" onclick="window.manageDomain('${vhost}')" title="Pengaturan Domain" style="width: 100%;">
                        <i class="ri-global-line"></i> ${isMapped ? 'Ubah Domain' : 'Hubungkan ke Publik'}
                    </button>
                </div>
            `;
            vhostContainer.appendChild(card);
        });
    }

    // Global Functions for inline clicks
    window.manageDomain = (vhost) => {
        openMappingModal(vhost);
    };

    // WIZARD LOGIC
    function openWizard() {
        wizardOverlay.classList.add('open');
        updateWizardContent();
    }

    function closeWizard() {
        wizardOverlay.classList.remove('open');
        loadDashboard(); // Refresh
    }

    btnReconfigure.addEventListener('click', () => {
        openWizard();
    });

    function updateWizardContent() {
        wizardSteps.forEach((step, index) => {
            step.classList.remove('active', 'previous');
            if (index + 1 < currentStep) step.classList.add('previous');
            if (index + 1 === currentStep) step.classList.add('active');
        });
        
        progressBar.style.width = `${(currentStep / totalSteps) * 100}%`;
        
        btnPrev.style.display = currentStep > 1 ? 'block' : 'none';
        btnNext.textContent = currentStep === totalSteps ? 'Selesai & Simpan' : 'Selanjutnya';
    }

    btnNext.addEventListener('click', async () => {
        if (currentStep === 1) {
            // Check if installed
            const res = await api('check_install');
            if (!res.installed) {
                alert("Cloudflared belum terdeteksi. Silakan pastikan sudah ada ditaruh di path yang benar, atau klik 'Cek Path' jika custom.");
                return;
            }
        }

        if (currentStep < totalSteps) {
            currentStep++;
            updateWizardContent();
        } else {
            // Finish
            const oldText = btnNext.textContent;
            btnNext.textContent = 'Menyimpan...';

            const formData = new FormData();
            formData.append('tunnel_name', inputTunnelName.value.trim());
            formData.append('cloudflared_path', wizardInputPath.value.trim());

            await api('save_settings', { method: 'POST', body: formData });
            
            checkStatus(); // re-init
            closeWizard();
            btnNext.textContent = oldText;
            currentStep = 1;
            updateWizardContent();
        }
    });

    btnPrev.addEventListener('click', () => {
        if (currentStep > 1) {
            currentStep--;
            updateWizardContent();
        }
    });

    btnCheckPath.addEventListener('click', async () => {
        const path = wizardInputPath.value.trim();
        const formData = new FormData();
        formData.append('tunnel_name', inputTunnelName.value.trim());
        formData.append('cloudflared_path', path);
        // Save temporary settings then check install
        await api('save_settings', { method: 'POST', body: formData });
        
        pathCheckResult.innerHTML = '<i class="ri-loader-4-line spin"></i> Memeriksa...';
        pathCheckResult.style.color = 'var(--text-muted)';
        
        const res = await api('check_install');
        if (res.installed) {
            pathCheckResult.innerHTML = `<i class="ri-checkbox-circle-line"></i> Ditemukan: ${res.version}`;
            pathCheckResult.style.color = 'var(--success)';
        } else {
            pathCheckResult.innerHTML = `<i class="ri-error-warning-line"></i> Tidak ditemukan di path tersebut!`;
            pathCheckResult.style.color = 'var(--danger)';
        }
    });

    btnLoginCf.addEventListener('click', async () => {
        btnLoginCf.innerHTML = '<i class="ri-loader-4-line spin"></i> Membuka Terminal...';
        await api('login_cloudflare');
        setTimeout(() => {
            btnLoginCf.innerHTML = '<i class="ri-checkbox-circle-line"></i> Lanjut Otorisasi di Terminal';
        }, 1000);
    });

    // Initialize
    checkStatus();

    // Polling every 10s to keep UI in sync
    setInterval(async () => {
        if(state.status === 'installed') {
            const runRes = await api('get_master_status');
            if (runRes.success) {
                if (state.isMasterRunning !== runRes.running) {
                    state.isMasterRunning = runRes.running;
                    updateMasterUI();
                    renderVhosts();
                }
            }
        }
    }, 10000);
});
