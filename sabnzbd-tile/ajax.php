<?php
include('/usr/local/emhttp/plugins/sabnzbd-tile/includes/config.php');
header('Content-Type: application/json');

if (empty($cfg['APIKEY'])) {
    echo json_encode(['error' => 'not_configured']);
    exit;
}

$host = rtrim($cfg['HOST'], '/');
$key  = $cfg['APIKEY'];
$ctx  = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);

$qres = @file_get_contents("$host/api?mode=queue&apikey=$key&output=json&limit=1", false, $ctx);
if ($qres === false) {
    echo json_encode(['error' => 'connect_failed']);
    exit;
}

$out = ['speed' => '', 'eta' => '', 'paused' => false, 'queue' => [], 'last' => ''];

$qdata = json_decode($qres, true);
if ($qdata && isset($qdata['queue'])) {
    $q = $qdata['queue'];
    // SABnzbd reports KiB per second; show it in the unit chosen in settings
    $kbps = (float)($q['kbpersec'] ?? 0);
    $out['speed']  = $cfg['UNITS'] === 'Mb'
        ? number_format($kbps * 1024 * 8 / 1000000, 0, '.', '') . ' Mbps'
        : number_format($kbps / 1024, 1, '.', '') . ' MB/s';
    $out['eta']    = $q['timeleft'] ?? '';
    $out['paused'] = (bool)($q['paused'] ?? false);

    foreach (($q['slots'] ?? []) as $slot) {
        $out['queue'][] = [
            'name'   => $slot['filename'] ?? '',
            'status' => $slot['status'] ?? 'Downloading',
            'pct'    => (int)($slot['percentage'] ?? 0),
        ];
    }
}

$hres = @file_get_contents("$host/api?mode=history&apikey=$key&output=json&limit=1", false, $ctx);
if ($hres !== false) {
    $hdata = json_decode($hres, true);
    if ($hdata && isset($hdata['history']['slots'][0])) {
        $out['last'] = $hdata['history']['slots'][0]['name'] ?? '';
    }
}

// connected servers: only name and connection counts are passed to the browser
$sres = @file_get_contents("$host/api?mode=fullstatus&skip_dashboard=1&apikey=$key&output=json", false, $ctx);
$sdata = $sres !== false ? json_decode($sres, true) : null;
$out['servers'] = [];
foreach (($sdata['status']['servers'] ?? []) as $srv) {
    $out['servers'][] = [
        'name'   => $srv['servername'] ?? '',
        'active' => (int)($srv['serveractiveconn'] ?? 0),
        'total'  => (int)($srv['servertotalconn'] ?? 0),
    ];
}

// graph, peak and average collected by sampler.php, in the chosen unit
$live = json_decode((string)@file_get_contents('/tmp/sabnzbd-tile/live.json'), true);
if ($live) {
    $mbit = $cfg['UNITS'] === 'Mb';
    $conv = function ($k) use ($mbit) { return round($mbit ? $k * 1024 * 8 / 1000000 : $k / 1024, $mbit ? 0 : 1); };
    $unit = $mbit ? ' Mbps' : ' MB/s';
    $s = $live['stats'];
    // a speed shown in the header counts toward the peak even if the sampler missed it
    $seenFile = '/tmp/sabnzbd-tile/seen';
    $seen = (float)@file_get_contents($seenFile);
    $now  = (float)($qdata['queue']['kbpersec'] ?? 0);
    if ($now > max($seen, $s['peak'])) { $seen = $now; @file_put_contents($seenFile, (string)$now, LOCK_EX); }
    $s['peak'] = max($s['peak'], $seen);
    $out['hist'] = array_map($conv, $live['hist']);
    $out['peak'] = $s['peak'] > 0 ? $conv($s['peak']) . $unit : '';
    $out['avg']  = $s['count'] > 0 ? $conv($s['sum'] / $s['count']) . $unit : '';
}

echo json_encode($out);