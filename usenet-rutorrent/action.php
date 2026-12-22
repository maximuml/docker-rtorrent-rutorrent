<?php

require_once(dirname(__FILE__) . "/../../php/xmlrpc.php");
require_once(dirname(__FILE__) . "/../../php/rtorrent.php");
require_once(dirname(__FILE__) . "/../../php/cache.php");
require_once(dirname(__FILE__) . "/../../php/settings.php");
require_once(dirname(__FILE__) . "/../../php/which.php");
require_once(dirname(__FILE__) . '/../_task/task.php');
eval(FileUtil::getPluginConf('usenet'));

function usenetTaskError($error)
{
    return([ "no" => -1, "pid" => 0, "status" => 255, "log" => [], "errors" => [$error] ]);
}

function usenetTorrentInfo($hash, &$error)
{
    $req = new rXMLRPCRequest([
        new rXMLRPCCommand("d.is_open", $hash),
        new rXMLRPCCommand("d.get_name", $hash),
        new rXMLRPCCommand("d.get_base_path", $hash),
        new rXMLRPCCommand("d.get_complete", $hash),
    ]);
    if (!$req->success()) {
        $error = $req->faultString ?: "Can't query rTorrent";
        return(null);
    }

    $isOpen = intval($req->val[0]) !== 0;
    $name = trim(rXMLRPCRequest::unescapeValue($req->val[1]));
    $source = trim(rXMLRPCRequest::unescapeValue($req->val[2]));
    $complete = intval($req->val[3]) !== 0;

    if ($source === '' && !$isOpen) {
        $openReq = new rXMLRPCRequest([
            new rXMLRPCCommand("d.open", $hash),
            new rXMLRPCCommand("d.get_base_path", $hash),
            new rXMLRPCCommand("d.close", $hash),
        ]);
        if ($openReq->success()) {
            $source = trim(rXMLRPCRequest::unescapeValue($openReq->val[1]));
        }
    }

    return([
        "open" => $isOpen,
        "name" => $name,
        "source" => $source,
        "complete" => $complete,
    ]);
}

function usenetNzbBaseName($name, $hash)
{
    $name = str_replace(['\\', '/'], '_', (string)$name);
    $name = preg_replace('/[\x00-\x1f\x7f]+/u', '_', $name);
    $name = trim((string)$name, " \t.");
    if ($name === '') {
        $name = $hash;
    }
    if (function_exists('mb_substr')) {
        $name = mb_substr($name, 0, 120);
    } else {
        $name = substr($name, 0, 120);
    }
    return($name);
}

$ret = [];
if (isset($_REQUEST['cmd'])) {
    switch ($_REQUEST['cmd']) {
        case "usenet":
            {
                ignore_user_abort(true);
                set_time_limit(0);

                $error = "Invalid parameters";
                $hash = strtolower(trim($_REQUEST['hash'] ?? ''));
                if (!preg_match('/^[0-9a-f]{40}$/', $hash)) {
                    $ret = usenetTaskError($error);
                    break;
                }

                if (empty($nyuuConfig) || !is_file($nyuuConfig)) {
                    $ret = usenetTaskError("Nyuu config is missing: configure usenet plugin first");
                    break;
                }

                $torrentError = '';
                $torrent = usenetTorrentInfo($hash, $torrentError);
                if ($torrent === null) {
                    $ret = usenetTaskError($torrentError);
                    break;
                }
                if (!$torrent["complete"]) {
                    $ret = usenetTaskError("Torrent is not complete");
                    break;
                }

                $source = $torrent["source"];
                $settings = rTorrentSettings::get();
                if ($source === ''
                    || !$settings->correctReportedDirectory($source)
                    || !rTorrent::isInsideTopDirectory($source)
                    || !file_exists($source)) {
                    $ret = usenetTaskError("Torrent data does not exist");
                    break;
                }

                $groups = trim($_REQUEST['groups'] ?? $usenetDefaultGroups);
                if ($groups === '') {
                    $ret = usenetTaskError("Newsgroups are required");
                    break;
                }
                if (!preg_match('/^[A-Za-z0-9.+_-]+(?:,[A-Za-z0-9.+_-]+)*$/', $groups)) {
                    $ret = usenetTaskError("Invalid newsgroups list");
                    break;
                }

                $comment = trim($_REQUEST['comment'] ?? $torrent["name"]);
                if (preg_match('/[\r\n]/', $comment) || strlen($comment) > 300) {
                    $ret = usenetTaskError("Invalid post comment");
                    break;
                }

                $outdir = trim($_REQUEST['outdir'] ?? $usenetDefaultOutdir);
                if ($outdir !== '') {
                    if (!rTorrentSettings::get()->correctDirectory($outdir, true)
                        || !rTorrent::isInsideTopDirectory($outdir)
                        || !is_dir($outdir)) {
                        $ret = usenetTaskError("NZB output directory is invalid");
                        break;
                    }
                    $outdir = rtrim($outdir, '/');
                }

                $par2 = isset($_REQUEST['par2']) && $_REQUEST['par2'] == '1';
                $redundancy = trim($_REQUEST['redundancy'] ?? $usenetPar2Redundancy);
                if (preg_match('/^\d+(?:\.\d+)?$/', $redundancy)) {
                    $redundancy .= '%';
                }
                if (!preg_match('/^\d+(?:\.\d+)?%$/', $redundancy)) {
                    $ret = usenetTaskError("Invalid PAR2 redundancy");
                    break;
                }

                $archive = isset($_REQUEST['archive']) && $_REQUEST['archive'] == '1';
                $archiveVolume = strtoupper(trim($_REQUEST['volume'] ?? $usenetArchiveVolumeSize));
                if (!preg_match('/^[1-9]\d{0,4}[KMG]$/', $archiveVolume)) {
                    $ret = usenetTaskError("Invalid archive volume size");
                    break;
                }
                if ($archive && !findEXE($pathToRar) && !findEXE($pathTo7z)) {
                    $ret = usenetTaskError("Neither rar nor 7z is available");
                    break;
                }

                $task = new rTask([
                    'arg' => $torrent["name"],
                    'requester' => 'usenet',
                    'name' => 'usenet',
                    'hash' => $hash,
                    'groups' => $groups,
                ]);
                $taskDir = $task->makeDirectory();

                $nzbBase = usenetNzbBaseName($comment !== '' ? $comment : $torrent["name"], $hash);
                if ($outdir === '') {
                    $nzbPath = $taskDir . '/result.nzb';
                } else {
                    $nzbPath = $outdir . '/' . $nzbBase . '.nzb';
                    if (file_exists($nzbPath)) {
                        for ($i = 1; $i < 1000; $i++) {
                            $candidate = $outdir . '/' . $nzbBase . '-' . $i . '.nzb';
                            if (!file_exists($candidate)) {
                                $nzbPath = $candidate;
                                break;
                            }
                        }
                    }
                }

                $commands = [];
                $commands[] = escapeshellarg(dirname(__FILE__) . '/post.sh')
                    . ' ' . escapeshellarg($taskDir)
                    . ' ' . escapeshellarg($pathToNyuu)
                    . ' ' . escapeshellarg($nyuuConfig)
                    . ' ' . escapeshellarg($source)
                    . ' ' . escapeshellarg($nzbPath)
                    . ' ' . escapeshellarg($groups)
                    . ' ' . escapeshellarg($comment)
                    . ' ' . escapeshellarg($par2 ? '1' : '0')
                    . ' ' . escapeshellarg($pathToParpar)
                    . ' ' . escapeshellarg($redundancy)
                    . ' ' . escapeshellarg($usenetPar2SliceSize)
                    . ' ' . escapeshellarg($usenetPar2Memory)
                    . ' ' . escapeshellarg($archive ? '1' : '0')
                    . ' ' . escapeshellarg($archiveVolume)
                    . ' ' . escapeshellarg($pathToRar)
                    . ' ' . escapeshellarg($pathTo7z)
                    . ' ' . escapeshellarg($nzbBase);

                $ret = $task->start($commands, rTask::FLG_STRIP_LOGS | rTask::FLG_REMOVE_ASCII);
                break;
            }
        case "getnzb":
            {
                $dir = rTask::formatPath($_REQUEST['no'] ?? '');
                $file = $dir . '/result.nzb';
                if (!SendFile::send($file, 'application/x-nzb', basename($file), false)) {
                    header('HTTP/1.0 404 Not Found');
                }
                exit();
            }
    }
}

CachedEcho::send(JSON::safeEncode($ret), "application/json");
