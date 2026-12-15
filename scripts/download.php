<?php

declare(strict_types=1);

/**
 * Downloads INSPIRE Cadastral Parcels files from ČÚZK into data/raw/.
 *
 * Run from the project folder:
 *   php scripts/download.php                 (the default cadastral areas below)
 *   php scripts/download.php 659541 776530   (only the given codes)
 *
 * Codes of all cadastral areas: https://cuzk.gov.cz/pusobnost604 (KP Jičín)
 */

// ETRS89 (EPSG:4258) version: coordinates in degrees, ready for web maps.
const DOWNLOAD_URL = 'https://services.cuzk.gov.cz/gml/inspire/cp/epsg-4258/%d.zip';

const DEFAULT_AREAS = [
    659541, // Jičín
    725838, // Popovice u Jičína
    737828, // Radim u Jičína
    740225, // Robousy
    776530, // Valdice
];

$codes = $argc > 1 ? array_map('intval', array_slice($argv, 1)) : DEFAULT_AREAS;

$targetDir = __DIR__ . '/../data/raw';
if (!is_dir($targetDir)) {
    mkdir($targetDir, 0775, true);
}

$failed = 0;
foreach ($codes as $code) {
    try {
        downloadArea($code, $targetDir);
        echo "$code: OK\n";
    } catch (RuntimeException $e) {
        echo "$code: ERROR - {$e->getMessage()}\n";
        $failed++;
    }
}

// Exit code 1 tells the terminal that something went wrong.
exit($failed > 0 ? 1 : 0);



/**
 * Downloads one ZIP from ČÚZK, takes the XML file out of it
 * and saves it as data/raw/{code}.xml.
 *
 * Files are copied as streams (piece by piece), never loaded into memory whole:
 * the XML for Jičín alone is about 145 MB.
 */
function downloadArea(int $code, string $targetDir): void
{
    $zipPath = tempnam(sys_get_temp_dir(), 'cuzk');

    try {
        // copy() streams the download straight into the file.
        if (!@copy(sprintf(DOWNLOAD_URL, $code), $zipPath)) {
            throw new RuntimeException('download failed (wrong code or no internet?)');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('the downloaded file is not a ZIP');
        }
        // The ZIP contains one XML (GML) file.
        $entryName = $zip->getNameIndex(0);
        $zip->close();

        if ($entryName === false) {
            throw new RuntimeException('the ZIP is empty');
        }

        // "zip://archive.zip#file.xml" lets copy() stream one file out of the ZIP.
        if (!copy("zip://$zipPath#$entryName", "$targetDir/$code.xml")) {
            throw new RuntimeException('cannot unpack the ZIP');
        }
    } finally {
        unlink($zipPath); // always delete the temporary ZIP, also after an error
    }
}
