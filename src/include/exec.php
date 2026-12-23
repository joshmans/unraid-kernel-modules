<?php
// Kernel Modules plugin backend. All input is validated; nothing user-supplied reaches a shell unescaped.
$cfgdir = '/boot/config/plugins/kernelmods';
$conf   = "$cfgdir/modules.conf";   // name|enabled|params

header('Content-Type: application/json');

function out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}
function valid_name($n)   { return is_string($n) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $n); }
function valid_params($p) { return is_string($p) && strlen($p) <= 300 && preg_match('/^[A-Za-z0-9_=,.:+ -]*$/', $p); }
function norm($n)         { return str_replace('-', '_', $n); }

function read_conf() {
    global $conf;
    $rows = [];
    if (!is_file($conf)) return $rows;
    foreach (file($conf, FILE_IGNORE_NEW_LINES) as $line) {
        $line = rtrim($line, "\r");
        if ($line === '' || $line[0] === '#') continue;
        $p = explode('|', $line, 3);
        if (!valid_name($p[0])) continue;
        $rows[$p[0]] = ['name' => $p[0], 'enabled' => (($p[1] ?? '0') === '1'), 'params' => trim($p[2] ?? '')];
    }
    return $rows;
}
function write_conf($rows) {
    global $conf, $cfgdir;
    if (!is_dir($cfgdir)) mkdir($cfgdir, 0755, true);
    $txt = "# Managed by the Kernel Modules plugin: name|load at boot (1/0)|parameters\n";
    foreach ($rows as $r) $txt .= $r['name'] . '|' . ($r['enabled'] ? '1' : '0') . '|' . $r['params'] . "\n";
    $tmp = "$conf.tmp";
    file_put_contents($tmp, $txt, LOCK_EX);
    rename($tmp, $conf);
}
function run($cmd) {
    $o = [];
    exec($cmd . ' 2>&1', $o, $rc);
    return [$rc, trim(implode("\n", $o))];
}
function info($name) {
    $m = norm($name);
    $dir = "/sys/module/$m";
    $loaded = is_dir($dir);
    $builtin = $loaded && !file_exists("$dir/initstate");
    $file = trim((string)shell_exec('modinfo -F filename -- ' . escapeshellarg($name) . ' 2>/dev/null'));
    $exists = ($file !== '') || $loaded;
    $desc = '';
    if ($exists) $desc = trim((string)shell_exec('modinfo -F description -- ' . escapeshellarg($name) . ' 2>/dev/null | head -n1'));
    $refs = (!$builtin && $loaded && is_readable("$dir/refcnt")) ? (int)trim(file_get_contents("$dir/refcnt")) : 0;
    return ['exists' => $exists, 'loaded' => $loaded, 'builtin' => $builtin, 'refcnt' => $refs, 'description' => $desc];
}
function available() {
    $dep = '/lib/modules/' . php_uname('r') . '/modules.dep';
    $list = [];
    if (!is_readable($dep)) return $list;
    foreach (file($dep, FILE_IGNORE_NEW_LINES) as $line) {
        $path = strstr($line, ':', true);
        if ($path === false) continue;
        $base = preg_replace('/\.ko(\.(xz|zst|gz))?$/', '', basename($path));
        $parts = explode('/', $path);
        $cat = implode('/', array_slice($parts, 1, min(2, max(0, count($parts) - 2))));
        $list[] = ['name' => $base, 'cat' => $cat];
    }
    return $list;
}

$action = $_POST['action'] ?? '';   // POST only: Unraid checks the CSRF token on POST, not on GET
$name   = $_POST['name'] ?? '';

switch ($action) {
    case 'list':
        $rows = read_conf();
        $res = [];
        foreach ($rows as $r) $res[] = array_merge($r, info($r['name']));
        out(['kernel' => php_uname('r'), 'modules' => $res]);

    case 'available':
        out(['modules' => available()]);

    case 'info':
        if (!valid_name($name)) out(['error' => 'Invalid module name'], 400);
        out(array_merge(['name' => $name], info($name)));

    case 'save':   // add or update an entry
        if (!valid_name($name)) out(['error' => 'Invalid module name'], 400);
        $params = trim($_POST['params'] ?? '');
        if (!valid_params($params)) out(['error' => 'Parameters may only contain letters, digits and _ = , . : + -'], 400);
        $i = info($name);
        if (!$i['exists']) out(['error' => "Module '$name' does not exist for kernel " . php_uname('r')], 400);
        $rows = read_conf();
        $enabled = isset($_POST['enabled']) ? ($_POST['enabled'] === '1')
                 : (isset($rows[$name]) ? $rows[$name]['enabled'] : false);
        $rows[$name] = ['name' => $name, 'enabled' => $enabled, 'params' => $params];
        write_conf($rows);
        out(['ok' => true]);

    case 'remove': // forget the entry; does not unload
        if (!valid_name($name)) out(['error' => 'Invalid module name'], 400);
        $rows = read_conf();
        unset($rows[$name]);
        write_conf($rows);
        out(['ok' => true]);

    case 'load':
        if (!valid_name($name)) out(['error' => 'Invalid module name'], 400);
        $rows = read_conf();
        $params = isset($rows[$name]) ? $rows[$name]['params'] : '';
        $cmd = 'modprobe -- ' . escapeshellarg($name);
        foreach (preg_split('/\s+/', $params, -1, PREG_SPLIT_NO_EMPTY) as $p) $cmd .= ' ' . escapeshellarg($p);
        list($rc, $msg) = run($cmd);
        if ($rc !== 0) out(['error' => $msg ?: "modprobe exited with $rc"], 500);
        out(['ok' => true]);

    case 'unload': // never forced: refuses if the module is in use
        if (!valid_name($name)) out(['error' => 'Invalid module name'], 400);
        $i = info($name);
        if (!$i['loaded']) out(['error' => "$name is not loaded"], 400);
        if ($i['builtin']) out(['error' => "$name is built into the kernel and cannot be unloaded"], 400);
        list($rc, $msg) = run('modprobe -r -- ' . escapeshellarg($name));
        if ($rc !== 0) out(['error' => $msg ?: "modprobe -r exited with $rc"], 500);
        out(['ok' => true]);

    case 'apply':  // run the boot script now
        list($rc, $msg) = run('/usr/local/emhttp/plugins/kernelmods/scripts/apply.sh');
        out(['ok' => $rc === 0, 'output' => $msg]);

    default:
        out(['error' => 'Unknown action'], 400);
}
