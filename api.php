<?php
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$settingsFile = __DIR__ . '/settings.json';

// Utility: Run background process without hanging PHP on Windows
function runBackground($command) {
    pclose(popen("start \"\" /B " . $command, "r"));
}

// Utility: Run command and get output 
function runCommand($cmd) {
    return shell_exec($cmd . ' 2>&1');
}

// Utility: Settings
function getSettingsFile() {
    global $settingsFile;
    if (!file_exists($settingsFile)) {
        file_put_contents($settingsFile, json_encode([
            'settings' => ['tunnel_name' => 'laragon-tunnel', 'cloudflared_path' => ''],
            'mappings' => [],
            'active_tunnels' => [] // array of local_host currently active
        ]));
    }
    return json_decode(file_get_contents($settingsFile), true);
}

function saveSettingsFile($data) {
    global $settingsFile;
    file_put_contents($settingsFile, json_encode($data, JSON_PRETTY_PRINT));
}

$data = getSettingsFile();

// Find cloudflared executable. If path is set, use it. Otherwise assume it's in env PATH.
$cfExe = 'cloudflared';
if (!empty($data['settings']['cloudflared_path'])) {
    $path = rtrim($data['settings']['cloudflared_path'], '\\/');
    $cfExe = '"' . $path . '/cloudflared.exe"';
}

switch($action) {
    case 'check_install':
        $out = runCommand("$cfExe --version");
        if (strpos(strtolower($out), 'cloudflared version') !== false) {
            echo json_encode(['success' => true, 'installed' => true, 'version' => trim($out)]);
        } else {
            echo json_encode(['success' => false, 'installed' => false]);
        }
        break;

    case 'login_cloudflare':
        // Pop out a visible command prompt so the user can interact/auth
        pclose(popen("start cmd /k \"echo Proses Login Cloudflare... && echo Silakan ikuti instruksi browser yang terbuka. && $cfExe tunnel login\"", "r"));
        echo json_encode(['success' => true]);
        break;

    case 'get_settings':
        echo json_encode(['success' => true, 'settings' => $data['settings'], 'mappings' => $data['mappings']]);
        break;

    case 'save_settings':
        $tunnelName = $_POST['tunnel_name'] ?? 'laragon-tunnel';
        $cfPath = $_POST['cloudflared_path'] ?? '';
        
        $data['settings']['tunnel_name'] = $tunnelName;
        $data['settings']['cloudflared_path'] = $cfPath;
        saveSettingsFile($data);
        echo json_encode(['success' => true]);
        break;

    case 'get_vhosts':
        $laragonWww = dirname(__DIR__); // e.g. D:\laragon\www
        $vhosts = [];
        $dirs = array_filter(glob($laragonWww . '/*'), 'is_dir');
        foreach ($dirs as $dir) {
            $folderName = basename($dir);
            $vhosts[] = $folderName . '.test';
        }
        echo json_encode(['success' => true, 'vhosts' => $vhosts]);
        break;

    case 'save_mapping':
        $local = $_POST['local_host'] ?? '';
        $public = $_POST['public_domain'] ?? '';
        if ($local && $public) {
            $data['mappings'][$local] = $public;
            saveSettingsFile($data);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Lokal/Publik Invalid']);
        }
        break;

    case 'get_master_status':
        $tasklist = runCommand('wmic process where "name=\'cloudflared.exe\'" get commandline');
        $isRunning = strpos($tasklist, 'cloudflared') !== false;
        echo json_encode(['success' => true, 'running' => $isRunning]);
        break;

    case 'toggle_master_tunnel':
        $actionType = $_POST['action_type'] ?? ''; // 'start' or 'stop'
        
        // Kill existing tunnels unconditionally
        runCommand('taskkill /IM "cloudflared.exe" /F');
        usleep(500000); 

        if ($actionType === 'start') {
            $tunnelName = $data['settings']['tunnel_name'];
            if (empty($tunnelName)) $tunnelName = 'laragon-tunnel';

            // Cek apakah ada mapping
            if (empty($data['mappings'])) {
                echo json_encode(['success' => false, 'message' => 'Tidak ada domain publik yang dipetakan. Silakan isi Public Domain di salah satu Virtual Host Anda.']);
                exit;
            }

            // Pastikan tunnel dibuat
            runCommand("$cfExe tunnel create $tunnelName");

            // Generate the YAML Config File
            $configFile = __DIR__ . '/tunnel_config.yml';
            $yaml = "tunnel: $tunnelName\n";
            $ingressYaml = "ingress:\n";

            foreach ($data['mappings'] as $activeHost => $pub) {
                if (!empty($pub)) {
                    // Update DNS routes
                    runCommand("$cfExe tunnel route dns -f $tunnelName $pub");

                    $ingressYaml .= "  - hostname: $pub\n";
                    $ingressYaml .= "    service: http://127.0.0.1:80\n";
                    $ingressYaml .= "    originRequest:\n";
                    $ingressYaml .= "      httpHostHeader: $activeHost\n";
                }
            }
            $ingressYaml .= "  - service: http_status:404\n";
            $yaml .= $ingressYaml;
            file_put_contents($configFile, $yaml);

            // Run proses cloudflared background
            $logFile = __DIR__ . '/tunnel.log';
            $runCmd = "cmd /c \" $cfExe tunnel --config \"$configFile\" run $tunnelName > \"$logFile\" 2>&1 \"";
            runBackground($runCmd);
        }

        echo json_encode(['success' => true]);
        break;

    case 'create_autostart':
        $tunnelName = $data['settings']['tunnel_name'];
        if (empty($tunnelName)) $tunnelName = 'laragon-tunnel';
        $configFile = __DIR__ . '/tunnel_config.yml';
        $logFile = __DIR__ . '/tunnel.log';
        
        $startupFolder = getenv('APPDATA') . "\\Microsoft\\Windows\\Start Menu\\Programs\\Startup";
        if (!is_dir($startupFolder)) {
            echo json_encode(['success' => false, 'message' => 'Folder Startup Windows tidak ditemukan.']);
            exit;
        }

        $vbsPath = $startupFolder . "\\StartLaragonTunnels.vbs";
        
        // VBScript to run process fully hidden (0)
        $vbsCode = "Set objShell = CreateObject(\"WScript.Shell\")\n";
        $vbsCode .= "objShell.Run \"cmd /c \"\" $cfExe tunnel --config \"\"$configFile\"\" run $tunnelName > \"\"$logFile\"\" 2>&1 \"\"\", 0, False\n";
        
        if (file_put_contents($vbsPath, $vbsCode) !== false) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menulis file ke folder Startup. Pastikan Anda memiliki izin.']);
        }
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Action unknown.']);
}
