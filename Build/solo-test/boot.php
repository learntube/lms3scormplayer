<?php

/*
 * TYPO3 for Build/solo-test/smoke.php: the installation in APP_ROOT (with Composer: its vendor/; without: the
 * vendor/ of the TYPO3 package in typo3_src/), as the CLI backend user. Helpers for the checks:
 * $check(name, ok, detail) prints "ok"/"FAIL", $failed() counts the FAILs, $cli(arguments) runs a command of
 * TYPO3_CLI, $create/$update write records with the DataHandler, $storage() is the default file storage,
 * $fileOf(table, uid, field) the path of the file of a file field.
 *
 * The same file is in lms3scormplayer, lms3scormreport, lms3pdfslides and lms3scormcreator.
 */

declare(strict_types=1);

use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

$appRoot = (string)getenv('APP_ROOT');
$classLoader = require is_file($appRoot . '/vendor/autoload.php') ? $appRoot . '/vendor/autoload.php' : $appRoot . '/typo3_src/vendor/autoload.php';
SystemEnvironmentBuilder::run(0, SystemEnvironmentBuilder::REQUESTTYPE_BE | SystemEnvironmentBuilder::REQUESTTYPE_CLI);
Bootstrap::init($classLoader);
Bootstrap::initializeBackendUser(\TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication::class);
$GLOBALS['BE_USER']->authenticate();
$GLOBALS['LANG'] = GeneralUtility::makeInstance(LanguageServiceFactory::class)->create('default');
$db = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionByName('Default');

$failures = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$failures): void {
    echo $ok ? '  ok   ' : '  FAIL ', $name, $detail !== '' ? ': ' . $detail : '', "\n";
    $failures += $ok ? 0 : 1;
};
$failed = static function () use (&$failures): int {
    return $failures;
};
$cli = static function (string $arguments): array {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg((string)getenv('TYPO3_CLI')) . ' ' . $arguments . ' 2>&1', $output, $code);
    $lines = array_values(array_filter($output, static fn(string $line): bool => $line !== '' && stripos($line, 'searchable') === false && stripos($line, 'deprecat') === false));
    return [$code, implode("\n", $lines)];
};
$run = static function (array $data): DataHandler {
    $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
    $dataHandler->start($data, []);
    $dataHandler->process_datamap();
    foreach ($dataHandler->errorLog as $error) {
        echo "  DataHandler: $error\n";
    }
    return $dataHandler;
};
// records on the root page; the inline children are linked to their parent afterwards, with their real uids
$create = static function (string $table, array $fields) use ($run): int {
    $uid = (int)($run([$table => ['NEW1' => ['pid' => 1] + $fields]])->substNEWwithIDs['NEW1'] ?? 0);
    if ($uid <= 0) {
        throw new RuntimeException('not created: ' . $table);
    }
    return $uid;
};
$update = static function (string $table, int $uid, array $fields) use ($run): void {
    $run([$table => [$uid => $fields]]);
};
$storage = static function (): \TYPO3\CMS\Core\Resource\ResourceStorage {
    $repository = GeneralUtility::makeInstance(StorageRepository::class);
    if ($repository->getDefaultStorage() === null) {
        $repository->createLocalStorage('fileadmin', 'fileadmin/', 'relative', 'solo test', true);
    }
    return $repository->getDefaultStorage();
};
$fileOf = static function (string $table, int $uid, string $field): ?string {
    $references = GeneralUtility::makeInstance(FileRepository::class)->findByRelation($table, $field, $uid);
    return isset($references[0]) ? $references[0]->getOriginalFile()->getForLocalProcessing(false) : null;
};
$installed = static fn(string $key): bool => \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::isLoaded($key);
$contentTypes = static fn(): array => array_map('strval', array_column($GLOBALS['TCA']['tt_content']['columns']['CType']['config']['items'] ?? [], 'value'));
// the active LMS3 extensions
$lms3 = static fn(): string => implode(' ', array_values(array_filter(
    array_keys(GeneralUtility::makeInstance(\TYPO3\CMS\Core\Package\PackageManager::class)->getActivePackages()),
    static fn(string $key): bool => str_starts_with($key, 'lms3')
)));
$only = static fn(array $keys): bool => (static function (array $active) use ($keys): bool {
    sort($active);
    sort($keys);
    return $active === $keys;
})(explode(' ', $lms3()));
// a SCORM package as the Player plays it: unpacked, the start page found (its path in the package; '' for none)
$unpacked = static function (string $zipFile): string {
    $folder = sys_get_temp_dir() . '/solo-unpacked-' . bin2hex(random_bytes(4));
    $player = new \LMS3\Lms3scormplayer\Service\ScormPlayerService();
    $player->unpack($zipFile, $folder);
    $scorm2004 = false;
    $start = is_dir($folder) ? $player->resolveStartFile($folder, '/', $scorm2004) : '';
    exec('rm -rf ' . escapeshellarg($folder));
    return ltrim($start, '/');
};
