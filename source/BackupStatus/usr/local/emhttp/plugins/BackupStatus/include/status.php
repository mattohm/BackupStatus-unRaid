<?php
// Path to settings file
$settingsFile = "/boot/config/plugins/BackupStatus/settings.json";
if (!file_exists($settingsFile)) {
    http_response_code(404);
    echo "<span style='color: red;'>Error: Settings file not found</span>";
    exit;
}
$settings = json_decode(file_get_contents($settingsFile), true);
$entries = $settings['entries'] ?? [];

// Resolve a status_file value (exact path or glob pattern) to the newest matching file
function resolveStatusFile($pattern) {
    if ($pattern === '') return null;
    if (strpbrk($pattern, '*?[') === false) {
        return file_exists($pattern) ? $pattern : null;
    }
    $matches = glob($pattern) ?: [];
    if (!$matches) return null;
    usort($matches, fn($a, $b) => filemtime($b) <=> filemtime($a));
    return $matches[0];
}

// Look up a value in decoded JSON using dot notation, e.g. "borg_steps.create.exit_code"
function getByPath($data, $path) {
    if (!is_array($data) || $path === '') return null;
    foreach (explode('.', $path) as $segment) {
        if (!is_array($data) || !array_key_exists($segment, $data)) return null;
        $data = $data[$segment];
    }
    return $data;
}

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES); }

// Start generating HTML
$html = "<span id='status' style='margin-right:16px;font-weight: bold;cursor: pointer;'>";
foreach ($entries as $entry) {
    $statusPattern = $entry['status_file'] ?? '';
    $exitPath      = $entry['exit_code_path'] ?? '';
    $timestampPath = $entry['timestamp_path'] ?? '';
    $logPath       = $entry['log_path'] ?? '';
    $logFile       = $entry['log_file'] ?? '';
    $label         = $entry['label'] ?? 'Unknown';

    $statusFile = resolveStatusFile($statusPattern);

    if ($statusFile !== null) {
        $raw  = file_get_contents($statusFile);
        $data = json_decode($raw, true);

        // Exit code: from JSON path if configured, otherwise legacy plain-text file
        if ($exitPath !== '') {
            $exitCode = getByPath($data, $exitPath);
        } else {
            $exitCode = is_array($data) ? null : trim($raw);
        }
        $color = (is_numeric($exitCode) && (int)$exitCode === 0) ? 'green' : 'red';

        // Date: from JSON path if configured and valid, otherwise file mtime
        $ts = ($timestampPath !== '') ? getByPath($data, $timestampPath) : null;
        if (is_string($ts) && strtotime($ts)) {
            $modifiedDate = date('Y-m-d', strtotime($ts));
        } else {
            $modifiedDate = date('Y-m-d', filemtime($statusFile));
        }

        // Log file: from JSON path if configured and non-empty, otherwise settings value
        $logFromJson = ($logPath !== '') ? getByPath($data, $logPath) : null;
        if (is_string($logFromJson) && $logFromJson !== '') {
            $logFile = $logFromJson;
        }
    } else {
        $modifiedDate = 'File not found';
        $color = 'red';
    }
    // Resolve the log file (exact path or glob pattern) to the newest matching file
    $resolvedLog = resolveStatusFile($logFile);
    if ($resolvedLog !== null) {
        $logFile = $resolvedLog;
    }
    // Safely encode the log path for use inside the onclick attribute
    $logArg = h(json_encode($logFile, JSON_UNESCAPED_SLASHES));

    // Add clickable functionality to show the log file
    $html .= "
        <span title='" . h($label) . "' onclick='showLog({$logArg})' style='cursor: pointer;'>
          <font color='{$color}'>" . h($modifiedDate) . "</font>
          <small>" . h($label) . "</small>
        </span>&nbsp;";
}
$html .= "</span>";
echo $html;
?>