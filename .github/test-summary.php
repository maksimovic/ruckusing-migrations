<?php
/**
 * Writes a Markdown summary of a PHPUnit JUnit report: the totals, a table
 * per test class and the failing tests with their messages.
 *
 *     php .github/test-summary.php build/junit.xml "PHP 8.5" build/tests.md
 */
list(, $junit, $title, $markdown) = $argv;

$xml = simplexml_load_file($junit);
$suite = $xml->testsuite;

$count = function (SimpleXMLElement $node, $attribute) {
    return (int) $node[$attribute];
};

$out = array(
    '### Tests: ' . $title,
    '',
    sprintf(
        '**%d tests**, %d assertions · %d failures · %d errors · %d warnings · %d skipped · %.2fs',
        $count($suite, 'tests'),
        $count($suite, 'assertions'),
        $count($suite, 'failures'),
        $count($suite, 'errors'),
        $count($suite, 'warnings'),
        $count($suite, 'skipped'),
        (float) $suite['time']
    ),
    '',
    '| Class | Tests | Passed | Failed | Skipped |',
    '|---|---:|---:|---:|---:|',
);

foreach ($xml->xpath('//testsuite[@file]') as $class) {
    $failed = $count($class, 'failures') + $count($class, 'errors') + $count($class, 'warnings');
    $skipped = $count($class, 'skipped');
    $out[] = sprintf(
        '| %s | %d | %d | %d | %d |',
        $class['name'],
        $count($class, 'tests'),
        $count($class, 'tests') - $failed - $skipped,
        $failed,
        $skipped
    );
}

$problems = $xml->xpath('//testcase[failure or error or warning]');

if ($problems) {
    $out[] = '';
    $out[] = '#### Failed';
    $out[] = '';

    foreach ($problems as $case) {
        $detail = $case->xpath('failure|error|warning');
        $lines = array_values(array_filter(array_map('trim', explode("\n", (string) $detail[0]))));
        $message = isset($lines[1]) ? $lines[1] : (string) $detail[0]['type'];
        $out[] = sprintf('- `%s::%s`: %s', $case['class'], $case['name'], $message);
    }
}

file_put_contents($markdown, implode("\n", $out) . "\n");
