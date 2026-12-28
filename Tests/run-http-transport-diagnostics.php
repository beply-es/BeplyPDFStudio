<?php
/** Real loopback transport controls; no Core, database or tenant is loaded. */
declare(strict_types=1);

function need(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
function verifyTransport(bool $ok, string $name): void
{
    global $checks;
    $checks[$name] = $ok;
    if (!$ok) throw new AssertionError($name);
}

$source = file_get_contents(__DIR__ . '/run-http-export-contract.php');
$start = strpos($source, 'function requestHttp(');
$end = strpos($source, 'function formToken(', $start === false ? 0 : $start);
need($start !== false && $end !== false, 'Exact HTTP helper boundaries');
eval(substr($source, $start, $end - $start));

$checks = [];
$failures = [];
$errors = [];
$proof = ['requests' => []];
$server = null;
$dir = sys_get_temp_dir() . '/BeplyPdfTransport-' . getmypid();
need(!file_exists($dir) && mkdir($dir, 0700), 'Own transport fixture directory');
$nonce = bin2hex(random_bytes(16));
try {
    need(extension_loaded('curl'), 'PHP curl required');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    need(is_resource($socket), 'Own loopback port');
    $endpoint = stream_socket_get_name($socket, false);
    fclose($socket);
    $base = 'http://' . $endpoint;
    $router = $dir . '/router.php';
    $routerSource = '<?php header(' . var_export('X-Beply-Contract-Run: ' . $nonce, true) . '); '
        . 'header("Connection: close"); '
        . 'header("Set-Cookie: private_fixture_cookie=NEVER_PUBLISH_COOKIE"); '
        . 'if (str_starts_with($_SERVER["REQUEST_URI"], "/boom")) { '
        . 'http_response_code(500); header("Content-Type: text/html; charset=UTF-8"); '
        . 'error_log("BEP5495_SIMULATED_PHP_FATAL Cookie: NEVER_PUBLISH_COOKIE {\"password\":\"NEVER_PUBLISH_STDERR_JSON\"} contact=client.secret@example.test"); '
        . '$headPad = str_repeat("A", 205); '
        . 'echo "<h1>Fatal error in EditPedidoProveedor</h1>\n" '
        . '. "{\"password\":\"NEVER_PUBLISH_JSON\",\"token\":\"NEVER_PUBLISH_JSON_TOKEN\"}\n" '
        . '. "<input type=\"hidden\" name=\"multireqtoken\" value=\"NEVER_PUBLISH_HTML\">\n" '
        . '. "<input value=\"NEVER_PUBLISH_HTML_REV\" name=\"multireqtoken\">\n" '
        . '. "Contact: client.secret@example.test\n" '
        . '. "multireqtoken=NEVER_PUBLISH_CSRF\n\xFF\xFE" '
        . '. $headPad . "{\"password\":\"NEVER_PUBLISH_HEAD_SPLIT\"}" . str_repeat("X", 5000); '
        . 'exit; } '
        . 'header("Content-Type: application/pdf"); '
        . '$partial=str_starts_with($_SERVER["REQUEST_URI"],"/partial"); '
        . 'header("Content-Length: ".($partial?128:8)); echo "%PDF-1.7";';
    need(file_put_contents($router, $routerSource) === strlen($routerSource), 'Own router write');
    $server = proc_open(['php', '-d', 'log_errors=1', '-d', 'error_log=', '-S', $endpoint, '-t', $dir, $router],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $dir . '/server.stdout', 'a'],
         2 => ['file', $dir . '/server.stderr', 'a']], $pipes, $dir);
    need(is_resource($server), 'Own server process');
    $ready = false;
    for ($i = 0; $i < 30; $i++) {
        need(proc_get_status($server)['running'], 'Own server still running');
        $socket = @fsockopen('127.0.0.1', (int) substr(strrchr($endpoint, ':'), 1), $errno, $error, 0.1);
        if ($socket) { fclose($socket); $ready = true; break; }
        usleep(100000);
    }
    need($ready, 'Own server readiness');
    $caught = null;
    try {
        requestHttp('/partial?private_query=NEVER_PUBLISH_QUERY', 'inert_actor');
    } catch (RuntimeException $error) {
        $caught = $error;
    }
    verifyTransport($caught !== null, 'partial response stays a failed request');
    $diagnostic = $proof['transportFailure'] ?? [];
    verifyTransport(($diagnostic['curlCode'] ?? null) === CURLE_PARTIAL_FILE, 'native curl partial-file code preserved');
    verifyTransport(($diagnostic['curlDescription'] ?? null) === curl_strerror(CURLE_PARTIAL_FILE), 'bounded generic curl description');
    verifyTransport(($diagnostic['http'] ?? null) === 200, 'HTTP status alone does not turn partial transfer green');
    verifyTransport((int) ($diagnostic['expectedBytes'] ?? 0) === 128
        && (int) ($diagnostic['receivedBytes'] ?? 0) === 8, 'expected and received lengths preserved');
    verifyTransport(($diagnostic['serverRunning'] ?? null) === true, 'own server liveness preserved');
    verifyTransport(($diagnostic['exactInstance'] ?? null) === false, 'failed transfer does not claim nonce verification');
    verifyTransport($proof['requests'] === [], 'failed request is not appended as a completed PDF');
    $encoded = json_encode($diagnostic, JSON_THROW_ON_ERROR);
    verifyTransport(!str_contains($encoded, 'NEVER_PUBLISH_QUERY')
        && !str_contains($encoded, 'NEVER_PUBLISH_COOKIE'), 'diagnostic excludes query and cookie values');
    [$row, $body] = requestHttp('/complete', 'inert_actor');
    verifyTransport($row['http'] === 200 && $row['pdf'] && $row['exactInstance'] && $body === '%PDF-1.7',
        'complete control still requires the exact native response');
    verifyTransport(function_exists('collectServerErrorDiagnostics'), '5xx diagnostic collector is defined');
    verifyTransport(collectServerErrorDiagnostics(['requests' => [$row]], $dir) === null,
        'clean 200 proof emits no server error diagnostics');
    [$boomRow] = requestHttp('/boom?code=1&token=NEVER_PUBLISH_TOKEN&password=NEVER_PUBLISH_PW&email=pii%40example.test', 'inert_actor');
    verifyTransport($boomRow['http'] === 500 && $boomRow['exactInstance'], '500 response recorded with instance binding');
    verifyTransport(!str_contains((string) ($boomRow['path'] ?? ''), 'NEVER_PUBLISH')
        && !str_contains((string) ($boomRow['path'] ?? ''), 'pii%40example.test')
        && !str_contains((string) ($boomRow['path'] ?? ''), 'pii@example.test'),
        'recorded request path redacts sensitive query params and email PII');
    proc_terminate($server);
    proc_close($server);
    $server = null;
    // Append a tail-split secret right across the 512-byte tail cutoff of server.stderr.
    $tailSecretPrefix = str_repeat('P', 1200) . "\npassword=NEVER_PUBLISH_TAIL_SPLIT\n"
        . '{"password":"NEVER_PUBLISH_JSON_TAIL_SPLIT"} ';
    $tailAfter = str_repeat('Z', 490) . "\nBEP5495_SIMULATED_PHP_FATAL_END\n";
    file_put_contents($dir . '/server.stderr', $tailSecretPrefix . $tailAfter, FILE_APPEND);
    $serverDiag = collectServerErrorDiagnostics($proof, $dir, 400, 512);
    verifyTransport(is_array($serverDiag), '500 response produces server error diagnostics');
    verifyTransport(count($serverDiag['responses'] ?? []) === 1, 'exactly one 5xx response captured');
    $respDiag = $serverDiag['responses'][0] ?? [];
    verifyTransport(($respDiag['http'] ?? null) === 500
        && ($respDiag['bodyFile'] ?? null) === $boomRow['bodyFile']
        && ($respDiag['bodySha256'] ?? null) === $boomRow['bodySha256']
        && ($respDiag['bodyTruncated'] ?? null) === true, '5xx response metadata and truncation preserved');
    verifyTransport(str_contains((string) ($respDiag['bodyExcerpt'] ?? ''), 'Fatal error in EditPedidoProveedor')
        && strlen((string) ($respDiag['bodyExcerpt'] ?? '')) <= 400, '5xx response body excerpt bounded and captured');
    verifyTransport(str_contains((string) ($serverDiag['serverStderr'] ?? ''), 'BEP5495_SIMULATED_PHP_FATAL_END')
        && strlen((string) ($serverDiag['serverStderr'] ?? '')) <= 512, 'PHP server stderr captured and bounded');
    $proof['serverErrorDiagnostics'] = $serverDiag;
    $encodedFullProof = json_encode($proof, JSON_THROW_ON_ERROR);
    verifyTransport(!str_contains($encodedFullProof, 'NEVER_PUBLISH')
        && !str_contains($encodedFullProof, 'client.secret@example.test')
        && !str_contains($encodedFullProof, 'pii@example.test')
        && !str_contains($encodedFullProof, 'pii%40example.test'),
        'full emitted proof JSON redacts JSON/HTML/query/split secrets and email PII');
    // Direct adversarial check for secrets split across exact head and tail output cutoffs.
    $splitBody = str_repeat('B', 225) . '<input value="SECRET_HEAD_PART_SECRET_TAIL_PART" name="multireqtoken">' . str_repeat('C', 500);
    verifyTransport(str_contains(substr($splitBody, 0, 256), 'SECRET_HEAD_PART')
        && !str_contains(substr($splitBody, 0, 256), 'name="multireqtoken"'),
        'head-split fixture places SECRET_HEAD_PART inside 256-byte cutoff and key attribute after it');
    file_put_contents($dir . '/split-body.txt', $splitBody);
    $splitStderr = str_repeat('D', 1000) . "password=SECRET_HEAD_PART_SECRET_TAIL_PART\n" . str_repeat('E', 494);
    verifyTransport(str_contains(substr($splitStderr, -512), 'SECRET_TAIL_PART')
        && !str_contains(substr($splitStderr, -512), 'password='),
        'tail-split fixture places SECRET_TAIL_PART inside 512-byte cutoff and key before it');
    file_put_contents($dir . '/server.stderr', $splitStderr);
    $splitDiag = collectServerErrorDiagnostics(
        ['requests' => [['http' => 500, 'method' => 'GET', 'path' => '/boom?token=NEVER_PUBLISH_PATH', 'bodyFile' => 'split-body.txt', 'bodySha256' => hash('sha256', $splitBody), 'contentType' => 'text/html']]],
        $dir,
        256,
        512
    );
    $encodedSplitDiag = json_encode($splitDiag, JSON_THROW_ON_ERROR);
    verifyTransport(!str_contains($encodedSplitDiag, 'NEVER_PUBLISH')
        && !str_contains($encodedSplitDiag, 'SECRET_HEAD_PART')
        && !str_contains($encodedSplitDiag, 'SECRET_TAIL_PART')
        && str_contains((string) ($splitDiag['responses'][0]['bodyExcerpt'] ?? ''), '[REDACTED]')
        && str_contains((string) ($splitDiag['serverStderr'] ?? ''), str_repeat('E', 100)),
        'secrets straddling exact head and tail output truncation boundaries do not leak any fragment');
    // Direct adversarial check for secrets straddling the exact 65536-byte readBoundedFileWindow boundary.
    $winHeadBody = "<h1>WinHead 500</h1>\npassword=" . str_repeat('Y', 65475) . "\n"
        . '<input value="SECRET_HEAD_PART_SECRET_TAIL_PART" name="multireqtoken">' . "\n" . str_repeat('C', 200);
    verifyTransport(str_contains(substr($winHeadBody, 0, 65536), 'SECRET_HEAD_PART')
        && !str_contains(substr($winHeadBody, 0, 65536), 'name="multireqtoken"'),
        '65536-byte head-window fixture places SECRET_HEAD_PART inside window and key attribute after it');
    file_put_contents($dir . '/win-head-body.txt', $winHeadBody);
    $winTailStderr = str_repeat('P', 10000) . "\npassword=SECRET_HEAD_PART_SECRET_TAIL_PART\n"
        . 'password=' . str_repeat('X', 65488) . "\nBEP5495_WIN_TAIL_END\n";
    verifyTransport(str_contains(substr($winTailStderr, -65536), 'SECRET_TAIL_PART')
        && !str_contains(substr($winTailStderr, -65536), 'SECRET_HEAD_PART'),
        '65536-byte tail-window fixture places SECRET_TAIL_PART inside window and key before it');
    file_put_contents($dir . '/server.stderr', $winTailStderr);
    file_put_contents($dir . '/server.stdout', $winTailStderr);
    [$rawHeadWin] = readBoundedFileWindow($dir . '/win-head-body.txt', 65536, false);
    [$rawTailWin] = readBoundedFileWindow($dir . '/server.stderr', 65536, true);
    verifyTransport(!str_contains($rawHeadWin, 'SECRET_HEAD_PART')
        && !str_contains($rawHeadWin, 'SECRET_TAIL_PART')
        && !str_contains($rawTailWin, 'SECRET_HEAD_PART')
        && !str_contains($rawTailWin, 'SECRET_TAIL_PART'),
        'readBoundedFileWindow drops partial boundary lines at exact 65536-byte head and tail limits');
    $winDiag = collectServerErrorDiagnostics(
        ['requests' => [['http' => 500, 'method' => 'GET', 'path' => '/boom?token=SECRET_HEAD_PART', 'bodyFile' => 'win-head-body.txt', 'bodySha256' => hash('sha256', $winHeadBody), 'contentType' => 'text/html']]],
        $dir,
        256,
        512
    );
    $encodedWinDiag = json_encode($winDiag, JSON_THROW_ON_ERROR);
    verifyTransport(!str_contains($encodedWinDiag, 'SECRET_HEAD_PART')
        && !str_contains($encodedWinDiag, 'SECRET_TAIL_PART')
        && str_contains((string) ($winDiag['responses'][0]['bodyExcerpt'] ?? ''), 'WinHead 500')
        && str_contains((string) ($winDiag['serverStderr'] ?? ''), 'BEP5495_WIN_TAIL_END')
        && str_contains((string) ($winDiag['serverStdout'] ?? ''), 'BEP5495_WIN_TAIL_END'),
        'secrets straddling exact 65536-byte readBoundedFileWindow head and tail boundaries do not leak');
    // Single-line >65536-byte files without newlines fail closed at the window boundary.
    $singleLineOversized = str_repeat('M', 65520) . 'SECRET_HEAD_PART_SECRET_TAIL_PART' . str_repeat('N', 65520);
    file_put_contents($dir . '/single-line-oversized.txt', $singleLineOversized);
    [$singleHeadWin] = readBoundedFileWindow($dir . '/single-line-oversized.txt', 65536, false);
    [$singleTailWin] = readBoundedFileWindow($dir . '/single-line-oversized.txt', 65536, true);
    verifyTransport($singleHeadWin === '' && $singleTailWin === '',
        'single-line >65536-byte files without newlines fail closed instead of exposing partial secrets');
    // C3: Large (>1 MiB) stderr, stdout and 5xx body files must be read boundedly without leaking secrets.
    $oneMiBChunk = str_repeat("L", 1024 * 1024);
    $largeStderr = $oneMiBChunk . "\n{\"password\":\"NEVER_PUBLISH_LARGE_STDERR\"} large.pii@example.test\n" . str_repeat('S', 460) . "\nBEP5495_LARGE_STDERR_TAIL\n";
    $largeStdout = $oneMiBChunk . "\n<input name=\"multireqtoken\" value=\"NEVER_PUBLISH_LARGE_STDOUT\"> large.pii@example.test\n" . str_repeat('O', 460) . "\nBEP5495_LARGE_STDOUT_TAIL\n";
    $largeBody = "<h1>Large 500</h1> {\"password\":\"NEVER_PUBLISH_LARGE_BODY\"} large.pii@example.test\n" . $oneMiBChunk;
    file_put_contents($dir . '/server.stderr', $largeStderr);
    file_put_contents($dir . '/server.stdout', $largeStdout);
    file_put_contents($dir . '/large-body.txt', $largeBody);
    $largeDiag = collectServerErrorDiagnostics(
        ['requests' => [['http' => 500, 'method' => 'POST', 'path' => '/boom?secret=NEVER_PUBLISH_LARGE_PATH', 'bodyFile' => 'large-body.txt', 'bodySha256' => hash('sha256', $largeBody), 'contentType' => 'text/html']]],
        $dir,
        256,
        512
    );
    verifyTransport(is_array($largeDiag)
        && ($largeDiag['serverStderrBytes'] ?? 0) > 1048576
        && ($largeDiag['serverStderrTruncated'] ?? false) === true
        && strlen((string) ($largeDiag['serverStderr'] ?? '')) <= 512
        && str_contains((string) ($largeDiag['serverStderr'] ?? ''), 'BEP5495_LARGE_STDERR_TAIL'),
        'large >1 MiB stderr is read boundedly and keeps sanitized tail');
    verifyTransport(($largeDiag['serverStdoutBytes'] ?? 0) > 1048576
        && ($largeDiag['serverStdoutTruncated'] ?? false) === true
        && strlen((string) ($largeDiag['serverStdout'] ?? '')) <= 512
        && str_contains((string) ($largeDiag['serverStdout'] ?? ''), 'BEP5495_LARGE_STDOUT_TAIL'),
        'large >1 MiB stdout is read boundedly and keeps sanitized tail');
    verifyTransport(($largeDiag['responses'][0]['bodyBytes'] ?? 0) > 1048576
        && ($largeDiag['responses'][0]['bodyTruncated'] ?? false) === true
        && strlen((string) ($largeDiag['responses'][0]['bodyExcerpt'] ?? '')) <= 256,
        'large >1 MiB 5xx body is read boundedly');
    $encodedLargeDiag = json_encode($largeDiag, JSON_THROW_ON_ERROR);
    verifyTransport(!str_contains($encodedLargeDiag, 'NEVER_PUBLISH')
        && !str_contains($encodedLargeDiag, 'large.pii@example.test'),
        'large >1 MiB diagnostics leak no secrets or PII');
    verifyTransport(str_contains($source, "'-d','log_errors=1','-d','error_log='"),
        'HTTP contract server forces PHP error_log to stderr');
    $collectorSource = substr($source, strpos($source, 'function collectServerErrorDiagnostics('), 2000);
    verifyTransport(!str_contains($collectorSource, 'file_get_contents(')
        && str_contains($source, 'function readBoundedFileWindow(')
        && str_contains($source, 'fseek(')
        && str_contains($source, 'fread('),
        'diagnostic collector uses bounded fopen/fseek/fread instead of file_get_contents');
    verifyTransport(str_contains($source, 'try{$serverDiag=collectServerErrorDiagnostics($proof,$dir);')
        && str_contains($source, 'catch(Throwable $diagError)')
        && str_contains($source, 'JSON_INVALID_UTF8_SUBSTITUTE'),
        'HTTP contract finally protects collectServerErrorDiagnostics with try/catch Throwable');
} catch (AssertionError $error) {
    $failures[] = $error->getMessage();
} catch (Throwable $error) {
    $errors[] = get_class($error);
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    foreach (glob($dir . '/*') as $path) {
        if (!unlink($path)) $errors[] = 'OwnArtifactCleanupFailed';
    }
    if (!rmdir($dir)) $errors[] = 'OwnDirectoryCleanupFailed';
    echo json_encode(['scope' => 'real loopback transport only; no Core/database/tenant',
        'checks' => $checks, 'assertionFailures' => $failures, 'errors' => $errors,
        'sourceSha256' => hash('sha256', $source), 'ownDirectoryAbsent' => !file_exists($dir)],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
}
exit($failures === [] && $errors === [] ? 0 : 1);
