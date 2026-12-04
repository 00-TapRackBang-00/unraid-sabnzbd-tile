<?php
// Run by cron every minute: records SABnzbd speed every 10 s (KiB/s) for the tile graph.
if (PHP_SAPI !== 'cli') exit;
include(__DIR__ . '/includes/config.php');
if (empty($cfg['APIKEY'])) exit;

$dir = '/tmp/sabnzbd-tile';                                  // RAM: graph history
$statsFile = '/boot/config/plugins/sabnzbd-tile/stats.json'; // flash: peak + average
if (!is_dir($dir)) mkdir($dir, 0755, true);
$lock = fopen("$dir/lock", 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) exit;

$url = rtrim($cfg['HOST'], '/') . "/api?mode=queue&apikey={$cfg['APIKEY']}&output=json&limit=1";
$ctx = stream_context_create(['http' => ['timeout' => 4]]);
$read = function ($f, $d) { return is_file($f) ? (json_decode(file_get_contents($f), true) ?: $d) : $d; };
$write = function ($f, $d) { file_put_contents("$f.tmp", json_encode($d)); rename("$f.tmp", $f); };

for ($n = 0; $n < 6; $n++) {
    $start = microtime(true);
    $q = json_decode((string)@file_get_contents($url, false, $ctx), true);
    $k = (float)($q['queue']['kbpersec'] ?? 0);

    $live  = $read("$dir/live.json", []);
    $stats = $live['stats'] ?? $read($statsFile, ['peak' => 0, 'peakAt' => 0, 'sum' => 0, 'count' => 0]);
    $hist  = array_slice(array_merge($live['hist'] ?? [], [round($k)]), -180); // 30 min
    $newPeak = false;
    $seen = (float)@file_get_contents("$dir/seen"); // peaks the dashboard saw between samples
    if ($seen > $stats['peak']) { $stats['peak'] = $seen; $stats['peakAt'] = time(); $newPeak = true; }
    // average counts only real downloading (over 1 MB/s), not idle or unpacking pauses
    if ($k > 1024) { $stats['sum'] += $k; $stats['count']++; }
    if ($k > $stats['peak']) { $newPeak = $k > $stats['peak'] * 1.02; $stats['peak'] = $k; $stats['peakAt'] = time(); }
    $saved = $live['saved'] ?? 0;
    // spare the flash drive: save on a clearly new peak or every 15 minutes
    if (($newPeak && time() - $saved >= 60) || time() - $saved >= 900) { $write($statsFile, $stats); $saved = time(); }
    $write("$dir/live.json", ['hist' => $hist, 'stats' => $stats, 'saved' => $saved]);

    if ($n < 5) usleep((int)max(0, (10 - (microtime(true) - $start)) * 1e6));
}
