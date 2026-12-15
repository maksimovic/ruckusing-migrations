<?php
/**
 * Writes a Markdown summary of a Clover coverage report: the totals and a
 * table per folder under lib/. Used by CI for the job summary, the pull
 * request comment and the coverage status.
 *
 *     php .github/coverage-summary.php build/clover.xml build/coverage.md build/coverage-total.txt
 *
 * The third file gets a one-line total for the commit status.
 */
list(, $clover, $markdown, $total) = $argv;

$xml = simplexml_load_file($clover);

$areas = array();

foreach ($xml->xpath('//file') as $file) {
    $path = (string) $file['name'];

    if (!preg_match('~/lib/(.+)/[^/]+\.php$~', $path, $match)) {
        continue;
    }

    $area = $match[1];
    $metrics = $file->metrics;

    $areas += array($area => array('lines' => 0, 'covered' => 0, 'methods' => 0, 'covered_methods' => 0));
    $areas[$area]['lines'] += (int) $metrics['statements'];
    $areas[$area]['covered'] += (int) $metrics['coveredstatements'];
    $areas[$area]['methods'] += (int) $metrics['methods'];
    $areas[$area]['covered_methods'] += (int) $metrics['coveredmethods'];
}

$percent = function ($covered, $all) {
    return $all ? sprintf('%.1f%%', 100 * $covered / $all) : '–';
};

$project = $xml->project->metrics;
$lines = (int) $project['statements'];
$covered = (int) $project['coveredstatements'];
$methods = (int) $project['methods'];
$covered_methods = (int) $project['coveredmethods'];

ksort($areas);

$out = array(
    '### Code coverage',
    '',
    sprintf(
        '**Lines: %s** (%d of %d) · Methods: %s (%d of %d)',
        $percent($covered, $lines), $covered, $lines,
        $percent($covered_methods, $methods), $covered_methods, $methods
    ),
    '',
    '| Folder | Lines | Covered | Methods |',
    '|---|---:|---:|---:|',
);

foreach ($areas as $area => $a) {
    $out[] = sprintf('| %s | %d | %s | %s |', $area, $a['lines'], $percent($a['covered'], $a['lines']), $percent($a['covered_methods'], $a['methods']));
}

file_put_contents($markdown, implode("\n", $out) . "\n");
file_put_contents($total, sprintf('Lines %s (%d/%d)', $percent($covered, $lines), $covered, $lines));
