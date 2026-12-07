<?php

/*
 * The Player alone (Build/solo-test.sh): its plugin and tables, a SCORM 1.2 package unpacked and its start page found,
 * its command
 */

declare(strict_types=1);

require __DIR__ . '/boot.php';

$check('only the Player of the LMS3 extensions', $only(['lms3scormplayer']), $lms3());
$check('plugin', in_array('lms3scormplayer_scormplayeriframe', $contentTypes(), true));
$tables = $db->createSchemaManager()->listTableNames();
$check('tables', in_array('tx_lms3scormplayer_domain_model_scormpackage', $tables, true) && in_array('tx_lms3scormplayer_domain_model_userscormpackage', $tables, true));

$work = sys_get_temp_dir() . '/solo-player-' . bin2hex(random_bytes(4));
mkdir($work);
$zip = new ZipArchive();
$zip->open($work . '/package.zip', ZipArchive::CREATE);
$zip->addFromString('imsmanifest.xml', '<?xml version="1.0" encoding="UTF-8"?>
<manifest identifier="solo" version="1.0" xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2" xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2">
  <metadata><schema>ADL SCORM</schema><schemaversion>1.2</schemaversion></metadata>
  <organizations default="org"><organization identifier="org"><title>Solo</title><item identifier="i1" identifierref="r1"><title>Solo</title></item></organization></organizations>
  <resources><resource identifier="r1" type="webcontent" adlcp:scormtype="sco" href="start.html"><file href="start.html"/></resource></resources>
</manifest>');
$zip->addFromString('start.html', '<!doctype html><title>Solo</title><p>SCORM 1.2</p>');
$zip->close();
$check('SCORM package unpacked, start page found', $unpacked($work . '/package.zip') === 'start.html');
exec('rm -rf ' . escapeshellarg($work));

[$code] = $cli('lms3scormplayer:cleanup --help');
$check('command lms3scormplayer:cleanup', $code === 0);

exit($failed() > 0 ? 1 : 0);
