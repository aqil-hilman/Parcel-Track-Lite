<?php
declare(strict_types=1);
// Command-line version of the retention job (P3). On InfinityFree there is no command line or cron:
// use the Admin dashboard button instead, which also runs automatically once a day.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/bootstrap.php';
$apply = in_array('--apply', $argv, true);
$onlyId = null;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--parcel-id=')) {
        $onlyId = positive_id(substr($argument, 12));
    }
}
try {
    $result = run_retention($apply, $onlyId);
} catch (Throwable $error) {
    technical_error($error);
    fwrite(STDERR, "Retention did not complete. Check private logs.\n");
    exit(1);
}
echo $result['eligible'] . " delivered parcels are eligible for anonymisation.\n";
echo $apply ? "Anonymised " . $result['anonymised'] . " parcels. Review backup retention separately.\n"
    : "Dry run only. Use --apply to anonymise recipient details and remove retained proof photos.\n";
