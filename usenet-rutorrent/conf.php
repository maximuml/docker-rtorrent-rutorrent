<?php

// Server-side Nyuu configuration. Keep this file outside the web root when possible:
// it contains the NNTP login and password. A sample is installed next to it as
// nyuu.dist.json by the Docker image.
$nyuuConfig = '/data/rutorrent/usenet/nyuu.json';

$pathToNyuu = 'nyuu';
$pathToParpar = 'parpar';
$pathToRar = 'rar';
$pathTo7z = '7z';

$usenetDefaultGroups = 'alt.binaries.test';
$usenetDefaultOutdir = '';
$usenetDefaultPar2 = true;
$usenetDefaultArchive = true;
$usenetArchiveVolumeSize = '100M';
$usenetPar2Redundancy = '10%';
$usenetPar2SliceSize = '2M';
$usenetPar2Memory = '1G';
