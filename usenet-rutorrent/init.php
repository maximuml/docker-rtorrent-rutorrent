<?php

eval(FileUtil::getPluginConf($plugin["name"]));

$theSettings->registerPlugin($plugin["name"], $pInfo["perms"]);

$jResult .= "plugin.usenetSettings = " . JSON::safeEncode([
    "groups" => $usenetDefaultGroups,
    "outdir" => $usenetDefaultOutdir,
    "par2" => $usenetDefaultPar2 ? 1 : 0,
    "archive" => $usenetDefaultArchive ? 1 : 0,
    "volume" => $usenetArchiveVolumeSize,
    "redundancy" => $usenetPar2Redundancy,
]) . ";";

if (empty($nyuuConfig) || !is_file($nyuuConfig)) {
    $jResult .= "plugin.disable(); plugin.showError('theUILang.usenetNoConfig');";
}
