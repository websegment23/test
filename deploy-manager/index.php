<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['httponly'=>true, 'secure'=>$https, 'samesite'=>'Strict']);
    session_start();
}

$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit('Не настроено. Скопируйте config.example.php в config.php и заполните настройки. См. README.md.');
}
$config = require $configFile;
$storage = rtrim((string)($config['storage_dir'] ?? (__DIR__ . '/storage')), '/');
$siteRoot = trim((string)($config['site_root'] ?? ''));
$gatewayUrl = trim((string)($config['gateway_url'] ?? ''));
$gatewaySecret = (string)($config['gateway_secret'] ?? '');
$gatewayReady = str_starts_with($gatewayUrl, 'https://') && preg_match('/^[a-f0-9]{64}$/', $gatewaySecret) === 1;
if (!is_dir($storage)) { @mkdir($storage, 0700, true); }
if (!is_dir($storage) || !is_writable($storage)) { http_response_code(500); exit('Нет прав записи в storage.'); }
$storageDenyFile = $storage . '/.htaccess';
if (!is_file($storageDenyFile) && file_put_contents($storageDenyFile, "Require all denied\nOptions -Indexes\n", LOCK_EX) === false) {
    http_response_code(500);
    exit('Не удалось закрыть storage от веб-доступа.');
}

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function fmtBytes($n): string { return $n === null ? 'неизвестно' : number_format((int)$n, 0, ',', ' ') . ' байт'; }
function diffHtml(string $patch): string {
    if ($patch === '') return '<span class="muted">Не удалось получить текстовое содержимое для сравнения. Возможно, это бинарный файл или файл превышает лимит GitHub Contents API (1 MiB).</span>';
    $patch = substr($patch, 0, 30000);
    $lines = explode("\n", $patch);
    $truncated = count($lines) > 600;
    if ($truncated) $lines = array_slice($lines, 0, 600);
    $html = '';
    foreach ($lines as $line) {
        $class = str_starts_with($line, '+') && !str_starts_with($line, '+++') ? 'diff-add' : (str_starts_with($line, '-') && !str_starts_with($line, '---') ? 'diff-del' : (str_starts_with($line, '@@') ? 'diff-hunk' : ''));
        $html .= '<span' . ($class !== '' ? ' class="' . $class . '"' : '') . '>' . h($line) . "</span>\n";
    }
    if ($truncated || strlen($patch) >= 30000) $html .= '<span class="muted">… показана только часть diff для ограничения размера.</span>';
    return $html;
}
function diffContentAt(array $cfg, string $owner, string $repo, string $path, string $ref): string {
    $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
    $file = api($cfg, "/repos/$owner/$repo/contents/$encodedPath?ref=" . rawurlencode($ref));
    if (($file['type'] ?? '') !== 'file' || ($file['encoding'] ?? '') !== 'base64' || !isset($file['content'])) throw new RuntimeException('GitHub не вернул текстовое содержимое файла.');
    $raw = base64_decode(str_replace(["\r", "\n"], '', (string)$file['content']), true);
    if ($raw === false || str_contains($raw, "\0")) throw new RuntimeException('Файл бинарный или его содержимое не удалось декодировать.');
    return $raw;
}
function makeFallbackDiff(string $old, string $new): string {
    if ($old === $new) return '';
    if (strlen($old) > 1048576 || strlen($new) > 1048576 || str_contains($old, "\0") || str_contains($new, "\0")) return '';
    $a = preg_split('/\\r?\\n/', $old) ?: [];
    $b = preg_split('/\\r?\\n/', $new) ?: [];
    if (count($a) > 5000 || count($b) > 5000) return '';
    $prefix = 0;
    while ($prefix < count($a) && $prefix < count($b) && $a[$prefix] === $b[$prefix]) $prefix++;
    $suffix = 0;
    while ($suffix < count($a)-$prefix && $suffix < count($b)-$prefix && $a[count($a)-1-$suffix] === $b[count($b)-1-$suffix]) $suffix++;
    $start = max(0, $prefix - 3);
    $out = ['--- старая версия', '+++ новая версия', '@@ строки ' . ($prefix+1) . ' @@'];
    for ($i=$start; $i<$prefix; $i++) $out[] = ' ' . $a[$i];
    for ($i=$prefix; $i<count($a)-$suffix; $i++) $out[] = '-' . $a[$i];
    for ($i=$prefix; $i<count($b)-$suffix; $i++) $out[] = '+' . $b[$i];
    $tailStart = count($a)-$suffix;
    $tailEnd = min(count($a), $tailStart+3);
    for ($i=$tailStart; $i<$tailEnd && $suffix>0; $i++) $out[] = ' ' . $a[$i];
    return implode("\n", $out);
}
function api(array $cfg, string $endpoint): array {
    if (!function_exists('curl_init')) throw new RuntimeException('На хостинге не включено PHP cURL.');
    $url = 'https://api.github.com' . $endpoint;
    $ch = curl_init($url);
    $headers = ['Accept: application/vnd.github+json', 'User-Agent: Igromir-Deploy/0.1'];
    $token = trim((string)($cfg['github_token'] ?? ''));
    if ($token !== '' && $token !== 'PASTE_FINE_GRAINED_TOKEN_HERE') $headers[] = 'Authorization: Bearer ' . $token;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 45]);
    $body = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($body === false) throw new RuntimeException('Ошибка GitHub API: ' . $err);
    $data = json_decode((string)$body, true);
    if ($status < 200 || $status >= 300 || !is_array($data)) {
        $message = is_array($data) ? (string)($data['message'] ?? 'Неизвестная ошибка') : 'Некорректный ответ';
        throw new RuntimeException('GitHub API (' . $status . '): ' . $message);
    }
    return $data;
}
function gatewayDeploy(array $cfg, string $path, string $bytes): array {
    if (!function_exists('curl_init')) throw new RuntimeException('На хостинге не включено PHP cURL.');
    $url=trim((string)($cfg['gateway_url']??'')); $secret=(string)($cfg['gateway_secret']??'');
    if (!str_starts_with($url,'https://') || preg_match('/^[a-f0-9]{64}$/', $secret) !== 1) throw new RuntimeException('Не настроен HTTPS-шлюз публикации.');
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$bytes,CURLOPT_RETURNTRANSFER=>true,
      CURLOPT_HTTPHEADER=>['Content-Type: application/octet-stream','Authorization: Bearer '.$secret,
      'X-Igromir-Path: '.base64_encode($path),'X-Igromir-SHA256: '.hash('sha256',$bytes)],
      CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>60,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_error($ch); curl_close($ch);
    if($body===false) throw new RuntimeException('Ошибка связи со шлюзом: '.$err);
    $r=json_decode((string)$body,true);
    if($status<200||$status>=300||!is_array($r)||empty($r['ok'])) throw new RuntimeException('Шлюз ('.$status.'): '.(is_array($r)?(string)($r['error']??'ошибка'):'некорректный ответ'));
    return ['bytes'=>(int)($r['bytes']??strlen($bytes)), 'backup'=>!empty($r['backup'])];
}
function gatewayInspect(array $cfg, array $paths): array {
    if (!function_exists('curl_init')) throw new RuntimeException('На хостинге не включено PHP cURL.');
    $url=trim((string)($cfg['gateway_url']??'')); $secret=(string)($cfg['gateway_secret']??'');
    if (!str_starts_with($url,'https://') || preg_match('/^[a-f0-9]{64}$/', $secret) !== 1) throw new RuntimeException('Не настроен HTTPS-шлюз публикации.');
    $payload=json_encode(['paths'=>array_values($paths)], JSON_UNESCAPED_SLASHES);
    if($payload===false) throw new RuntimeException('Не удалось подготовить список файлов для проверки.');
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_RETURNTRANSFER=>true,
      CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$secret,'X-Igromir-Action: inspect'],
      CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>60,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_error($ch); curl_close($ch);
    if($body===false) throw new RuntimeException('Ошибка связи со шлюзом: '.$err);
    $r=json_decode((string)$body,true);
    if($status<200||$status>=300||!is_array($r)||empty($r['ok'])) throw new RuntimeException('Шлюз проверки ('.$status.'): '.(is_array($r)?(string)($r['error']??'ошибка'):'некорректный ответ'));
    return is_array($r['files']??null) ? $r['files'] : [];
}

function stateRead(string $storage): array {
    $p = $storage . '/state.json';
    if (!is_file($p)) return [];
    $raw = file_get_contents($p);
    if ($raw === false) throw new RuntimeException('Не удалось прочитать состояние менеджера.');
    $v = json_decode($raw, true);
    if (!is_array($v) || json_last_error() !== JSON_ERROR_NONE) throw new RuntimeException('Файл состояния повреждён. Не удаляйте его: сначала сделайте резервную копию и проверьте storage/state.json.');
    return $v;
}
function stateWrite(string $storage, array $state): void {
    $tmp = $storage . '/state.tmp';
    $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || file_put_contents($tmp, $json, LOCK_EX) === false) throw new RuntimeException('Не удалось записать временный файл состояния.');
    @chmod($tmp, 0600);
    if (!rename($tmp, $storage . '/state.json')) { @unlink($tmp); throw new RuntimeException('Не удалось сохранить состояние менеджера.'); }
}
function stateForBranch(array $state, string $branch, string $defaultBranch): array {
    if (isset($state['branches']) && is_array($state['branches']) && isset($state['branches'][$branch]) && is_array($state['branches'][$branch])) return $state['branches'][$branch];
    if ($branch === $defaultBranch && !empty($state['deployed_commit'])) {
        return array_intersect_key($state, array_flip(['deployed_commit','initialized_at','deployed_at','pending_commit','pending_paths']));
    }
    return [];
}
function stateSaveBranch(string $storage, array $state, string $branch, string $defaultBranch, array $branchState): void {
    if (!isset($state['branches']) || !is_array($state['branches'])) $state['branches'] = [];
    if (!empty($state['deployed_commit']) && !isset($state['branches'][$defaultBranch])) {
        $state['branches'][$defaultBranch] = array_intersect_key($state, array_flip(['deployed_commit','initialized_at','deployed_at','pending_commit','pending_paths']));
    }
    unset($state['deployed_commit'], $state['initialized_at'], $state['deployed_at'], $state['pending_commit'], $state['pending_paths']);
    $state['branches'][$branch] = $branchState;
    stateWrite($storage, $state);
}
function deploymentPath(string $path): ?string {
    if (str_starts_with($path, 'public_html/')) $target = substr($path, strlen('public_html/'));
    elseif (str_starts_with($path, 'cms/')) $target = substr($path, strlen('cms/')); // legacy repository layout
    elseif (str_starts_with($path, 'custom/')) $target = $path;
    else return null;
    if ($target === '' || str_contains($target, "\0") || str_starts_with($target, '/') || str_contains($target, '\\')) return null;
    foreach (explode('/', $target) as $part) if ($part === '' || $part === '.' || $part === '..') return null;
    $lower = strtolower($target);
    foreach (['.git/', '.env', 'config.php', 'config.local.php', 'connect.php', 'connect-sample.php', 'storage/', 'vendor/', 'composer.lock'] as $blocked) {
        if (str_contains($lower, $blocked)) return null;
    }
    if (in_array($target, ['.htaccess', 'install.php', 'unpack.php', 'db/tables.sql', 'favicon.ico', 'images/login-logo.png'], true)) return null;
    foreach (['games/', 'files/', 'admin/tmp/', 'thumbs/', 'db/migrations/'] as $prefix) if (str_starts_with($target, $prefix)) return null;
    if (str_starts_with($target, 'content/') && !str_starts_with($target, 'content/themes/')) return null;
    if (preg_match('~^images/site-logo\\.(?:jpg|jpeg|png|gif)$~i', $target)) return null;
    return $target;
}
function safeRelative(string $path): bool { return deploymentPath($path) !== null; }
function deploymentTreeFiles(array $tree): array {
    if (!empty($tree['truncated'])) throw new RuntimeException('GitHub вернул неполное дерево файлов. Сравнение остановлено для безопасности.');
    $files = [];
    foreach (($tree['tree'] ?? []) as $node) {
        if (($node['type'] ?? '') !== 'blob' || !isset($node['path'], $node['sha'])) continue;
        $sourcePath = (string)$node['path'];
        $targetPath = deploymentPath($sourcePath);
        if ($targetPath === null) continue;
        if (isset($files[$targetPath])) throw new RuntimeException('Несколько файлов репозитория соответствуют одному пути сайта: ' . $targetPath);
        $files[$targetPath] = ['path'=>$sourcePath, 'sha'=>(string)$node['sha'], 'size'=>isset($node['size'])?(int)$node['size']:null];
    }
    return $files;
}
function logLine(string $storage, string $message): void {
    file_put_contents($storage . '/deploy.log', '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);
}
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf'];
}
function requireCsrf(): void {
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Проверка безопасности не пройдена. Обновите страницу.');
}

$error = ''; $notice = ''; $changes = $_SESSION['changes'] ?? []; $headSha = (string)($_SESSION['head_sha'] ?? '');
if (isset($_POST['logout'])) { requireCsrf(); $_SESSION = []; session_destroy(); header('Location: ./'); exit; }
if (isset($_POST['login'])) {
    $hash = (string)($config['admin_password_hash'] ?? '');
    if ($hash !== '' && password_verify((string)($_POST['password'] ?? ''), $hash)) {
        session_regenerate_id(true); $_SESSION['auth'] = true; $_SESSION['csrf'] = bin2hex(random_bytes(32)); header('Location: ./'); exit;
    }
    $error = 'Неверный пароль.';
}
$logged = !empty($_SESSION['auth']);
$defaultBranch = (string)($config['github_branch'] ?? 'main');
if (empty($_SESSION['selected_branch'])) $_SESSION['selected_branch'] = $defaultBranch;
$selectedBranch = (string)$_SESSION['selected_branch'];
$branches = [];
if ($logged) {
    try {
        $ownerForBranches = rawurlencode((string)$config['github_owner']);
        $repoForBranches = rawurlencode((string)$config['github_repo']);
        $branchData = api($config, "/repos/$ownerForBranches/$repoForBranches/branches?per_page=100");
        foreach ($branchData as $branchItem) {
            $name = (string)($branchItem['name'] ?? '');
            if ($name !== '' && !str_contains($name, "\0")) $branches[] = $name;
        }
        if (!in_array($selectedBranch, $branches, true)) $selectedBranch = $defaultBranch;
        if (!in_array($defaultBranch, $branches, true)) $branches[] = $defaultBranch;
        $_SESSION['selected_branch'] = $selectedBranch;
    } catch (Throwable $branchError) {
        $branches = [$defaultBranch];
        $error = 'Не удалось получить список веток: ' . $branchError->getMessage();
    }
}
if ($logged && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['login']) && !isset($_POST['logout'])) {
    try {
        requireCsrf();
        $owner = rawurlencode((string)$config['github_owner']); $repo = rawurlencode((string)$config['github_repo']);
        $branchName = (string)($_SESSION['selected_branch'] ?? $defaultBranch);
        $branch = rawurlencode($branchName);
        if (isset($_POST['choose_branch'])) {
            $requestedBranch = (string)($_POST['branch'] ?? '');
            if ($requestedBranch === '' || strlen($requestedBranch) > 255 || str_contains($requestedBranch, "\0") || preg_match('/[\\r\\n\\t ]/', $requestedBranch)) throw new RuntimeException('Укажите корректное название ветки GitHub.');
            $verifiedBranch = api($config, "/repos/$owner/$repo/branches/" . rawurlencode($requestedBranch));
            if ((string)($verifiedBranch['name'] ?? '') !== $requestedBranch) throw new RuntimeException('Ветка с таким названием не найдена в GitHub.');
            if (!in_array($requestedBranch, $branches, true)) $branches[] = $requestedBranch;
            $_SESSION['selected_branch'] = $requestedBranch;
            $_SESSION['changes'] = []; $_SESSION['head_sha'] = ''; $_SESSION['changes_branch'] = '';
            unset($_SESSION['deploy_results']);
            $selectedBranch = $requestedBranch;
            $changes = []; $headSha = '';
            $notice = 'Выбрана ветка ' . $requestedBranch . '. Теперь проверьте её изменения.';
        }
        if (isset($_POST['scan'])) {
            $commit = api($config, "/repos/$owner/$repo/commits/$branch");
            $headSha = (string)$commit['sha'];
            $state = stateRead($storage);
            $branchState = stateForBranch($state, $branchName, $defaultBranch);
            $base = (string)($branchState['deployed_commit'] ?? '');
            if ($base === '' && $branchName !== $defaultBranch) {
                $defaultState = stateForBranch($state, $defaultBranch, $defaultBranch);
                $base = (string)($defaultState['deployed_commit'] ?? '');
                if ($base !== '') {
                    $branchState = ['deployed_commit' => $base, 'initialized_at' => date(DATE_ATOM)];
                    stateSaveBranch($storage, $state, $branchName, $defaultBranch, $branchState);
                }
            }
            if ($base === '') {
                stateSaveBranch($storage, $state, $branchName, $defaultBranch, ['deployed_commit' => $headSha, 'initialized_at' => date(DATE_ATOM)]);
                $changes = []; $notice = 'Начальная точка сохранена. Сейчас сайт не обновлялся; следующие коммиты появятся в списке.';
            } elseif ($base === $headSha) {
                $changes = []; $notice = 'Изменений относительно последней опубликованной версии нет.';
            } else {
                // Compare deployment paths, not raw Git paths. This treats cms/ -> public_html/ as a
                // repository-only move when the blob is unchanged and avoids GitHub's 300-file compare cap.
                $baseTree = api($config, "/repos/$owner/$repo/git/trees/" . rawurlencode($base) . "?recursive=1");
                $headTree = api($config, "/repos/$owner/$repo/git/trees/" . rawurlencode($headSha) . "?recursive=1");
                $baseFiles = deploymentTreeFiles($baseTree);
                $headFiles = deploymentTreeFiles($headTree);
                $targetPaths = array_values(array_unique(array_merge(array_keys($baseFiles), array_keys($headFiles))));
                $changes = [];
                foreach ($targetPaths as $targetPath) {
                    $oldNode = $baseFiles[$targetPath] ?? null;
                    $newNode = $headFiles[$targetPath] ?? null;
                    if ($oldNode !== null && $newNode !== null && hash_equals($oldNode['sha'], $newNode['sha'])) continue;
                    $status = $oldNode === null ? 'added' : ($newNode === null ? 'removed' : 'modified');
                    $path = $newNode['path'] ?? $oldNode['path'];
                    $patch = '';
                    try {
                        $oldText = $oldNode === null ? '' : diffContentAt($config, $owner, $repo, $oldNode['path'], $base);
                        $newText = $newNode === null ? '' : diffContentAt($config, $owner, $repo, $newNode['path'], $headSha);
                        $patch = makeFallbackDiff($oldText, $newText);
                    } catch (Throwable $diffError) { $patch = ''; }
                    $additions = 0; $deletions = 0;
                    foreach (explode("\n", $patch) as $line) {
                        if (str_starts_with($line, '+') && !str_starts_with($line, '+++')) $additions++;
                        elseif (str_starts_with($line, '-') && !str_starts_with($line, '---')) $deletions++;
                    }
                    $changes[] = ['path'=>$path, 'target_path'=>$targetPath, 'status'=>$status,
                        'changes'=>$additions+$deletions, 'additions'=>$additions, 'deletions'=>$deletions,
                        'sha'=>(string)($newNode['sha'] ?? ''), 'patch'=>substr($patch, 0, 30000)];
                }
                if (!$changes) {
                    stateSaveBranch($storage, $state, $branchName, $defaultBranch,
                        ['deployed_commit'=>$headSha, 'deployed_at'=>date(DATE_ATOM), 'pending_commit'=>'', 'pending_paths'=>[]]);
                    $notice = 'Изменений файлов сайта нет. Обновлена точка сравнения; файлы сайта не изменялись.';
                }
                $hostInfo = [];
                if ($gatewayReady && $changes) {
                    try { $hostInfo = gatewayInspect($config, array_column($changes, 'target_path')); }
                    catch (Throwable $inspectError) { logLine($storage, 'WARN host file inspection failed: ' . $inspectError->getMessage()); }
                }
                foreach ($changes as &$change) {
                    $target = $change['target_path'];
                    $change['github_bytes'] = $headFiles[$target]['size'] ?? null;
                    $change['host_exists'] = isset($hostInfo[$target]) ? !empty($hostInfo[$target]['exists']) : null;
                    $change['host_bytes'] = isset($hostInfo[$target]) && !empty($hostInfo[$target]['exists']) ? (int)($hostInfo[$target]['size'] ?? 0) : null;
                }
                unset($change);
                $_SESSION['changes'] = $changes; $_SESSION['head_sha'] = $headSha; $_SESSION['changes_branch'] = $branchName;
                if ($changes) $notice = 'Найдено изменений файлов сайта в ветке ' . $branchName . ': ' . count($changes) . '. Выберите файлы для публикации.';
                elseif ($notice === '') $notice = 'Изменений файлов сайта нет. Файлы сайта не изменялись.';
            }
            $_SESSION['changes'] = $changes; $_SESSION['head_sha'] = $headSha; $_SESSION['changes_branch'] = $branchName;
        }
        if (isset($_POST['deploy'])) {
            if (!$gatewayReady) throw new RuntimeException('Сначала настройте HTTPS-шлюз публикации в config.php.');
            if ((string)($_SESSION['changes_branch'] ?? '') !== $branchName) throw new RuntimeException('Список изменений относится к другой ветке. Повторите проверку выбранной ветки.');
            $state = stateRead($storage);
            $branchState = stateForBranch($state, $branchName, $defaultBranch);
            $base = (string)($branchState['deployed_commit'] ?? '');
            $target = (string)($_SESSION['head_sha'] ?? '');
            $all = $_SESSION['changes'] ?? [];
            if ($base === '' || $target === '' || !$all) throw new RuntimeException('Сначала выполните проверку GitHub и убедитесь, что есть изменения.');
            $selected = array_values(array_intersect(array_map('strval', $_POST['paths'] ?? []), array_column($all, 'path')));
            $hasRemoved = count(array_filter($all, fn($f) => $f['status'] === 'removed')) > 0;
            $removedAcknowledged = !empty($_POST['acknowledge_removed']);
            if ($hasRemoved && !$removedAcknowledged) throw new RuntimeException('В изменениях есть удалённые в GitHub файлы. Подтвердите, что их нужно оставить на сайте.');
            $deployableBefore = array_values(array_filter($all, fn($f) => $f['status'] !== 'removed'));
            if (!$selected && $deployableBefore) throw new RuntimeException('Не выбраны файлы.');
            if (count($selected) > (int)($config['max_files_per_deploy'] ?? 100)) throw new RuntimeException('Слишком много файлов за одну публикацию.');
            $done = []; $results = [];
            foreach ($selected as $path) {
                $item = null; foreach ($all as $f) if ($f['path'] === $path) { $item = $f; break; }
                if (!$item || $item['status'] === 'removed') continue;
                $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
                $file = api($config, "/repos/$owner/$repo/contents/$encodedPath?ref=" . rawurlencode($target));
                if (($file['type'] ?? '') !== 'file' || !isset($file['content'])) throw new RuntimeException('GitHub не вернул содержимое файла: ' . $path);
                $raw = base64_decode(str_replace(["\r","\n"], '', (string)$file['content']), true);
                if ($raw === false) throw new RuntimeException('Не удалось декодировать файл: ' . $path);
                if (strlen($raw) > (int)($config['max_file_bytes'] ?? 10485760)) throw new RuntimeException('Файл превышает установленный лимит: ' . $path);
                $targetPath = (string)($item['target_path'] ?? deploymentPath($path) ?? '');
                if ($targetPath === '') throw new RuntimeException('Не удалось сопоставить путь репозитория с корнем сайта: ' . $path);
                $gatewayResult = gatewayDeploy($config, $targetPath, $raw);
                $done[] = $path; $results[] = ['path'=>$path, 'target_path'=>$targetPath, 'bytes'=>$gatewayResult['bytes'], 'backup'=>$gatewayResult['backup']];
                logLine($storage, 'DEPLOY ' . $path . ' -> ' . $targetPath . ' bytes=' . $gatewayResult['bytes'] . ' backup=' . ($gatewayResult['backup'] ? 'yes' : 'no') . ' commit=' . $target);
            }
            $_SESSION['deploy_results'] = $results;
            $deployable = $deployableBefore;
            $pending = (($branchState['pending_commit'] ?? '') === $target) ? (array)($branchState['pending_paths'] ?? []) : [];
            $pending = array_values(array_unique(array_merge($pending, $done)));
            $required = array_column($deployable, 'path');
            $complete = count(array_diff($required, $pending)) === 0 && (!$hasRemoved || $removedAcknowledged);
            if ($complete) {
                stateSaveBranch($storage, $state, $branchName, $defaultBranch, ['deployed_commit' => $target, 'deployed_at' => date(DATE_ATOM), 'pending_commit' => '', 'pending_paths' => []]);
                $notice = 'Опубликованы выбранные файлы: ' . count($done) . '. Все публикуемые изменения обработаны. Удалённые файлы не тронуты.';
                $_SESSION['changes'] = [];
            } else {
                stateSaveBranch($storage, $state, $branchName, $defaultBranch, ['deployed_commit' => $base, 'pending_commit' => $target, 'pending_paths' => $pending]);
                $notice = 'Опубликовано файлов: ' . count($done) . '. Остальные изменения остаются в списке для следующей публикации.';
                $_SESSION['changes'] = $all;
            }
            logLine($storage, 'RESULT ' . $notice);
            $changes = $_SESSION['changes'];
        }
    } catch (Throwable $e) { $error = $e->getMessage(); logLine($storage, 'ERROR ' . $e->getMessage()); }
}
?><!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Игромир — обновления</title>
<style>
:root{color-scheme:dark;font-family:Inter,system-ui,Arial,sans-serif;background:#101522;color:#edf1fa}*{box-sizing:border-box}body{margin:0;padding:28px 16px;background:radial-gradient(circle at 15% 0,#243456 0,transparent 36%),#101522}.wrap{max-width:980px;margin:auto}.top,.panel{background:#192235;border:1px solid #2d3b55;border-radius:16px;padding:20px;margin-bottom:16px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px}h1{font-size:22px;margin:0}h2{font-size:17px;margin:0 0 14px}.muted{color:#9eabc2;font-size:13px}.btn{border:0;border-radius:9px;padding:11px 16px;background:#7564dc;color:white;font-weight:650;cursor:pointer}.btn.secondary{background:#34435e}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}.notice,.error{padding:12px 14px;border-radius:10px;margin-bottom:16px;background:#173c35;color:#a8f0d7}.error{background:#48252d;color:#ffc0c8}.file{display:flex;gap:12px;align-items:flex-start;padding:12px 0;border-bottom:1px solid #2d3b55}.file:last-child{border:0}.file code{overflow-wrap:anywhere;color:#e1e8f7}.tag{font-size:11px;border-radius:20px;padding:4px 8px;background:#34435e;color:#dce6fa}.tag.added{background:#174d42}.tag.removed{background:#60333a}.login{max-width:420px;margin:10vh auto}.input{width:100%;padding:12px;border-radius:9px;border:1px solid #43516b;background:#101827;color:white;margin:10px 0 14px}button:focus,input:focus{outline:2px solid #a89cff;outline-offset:2px}
</style></head><body><main class="wrap">
<?php if (!$logged): ?><section class="panel login"><h1>Игромир · Deploy</h1><p class="muted">Вход в менеджер обновлений</p><?php if ($error): ?><div class="error"><?=h($error)?></div><?php endif; ?><form method="post"><label>Пароль администратора</label><input class="input" type="password" name="password" required autofocus><button class="btn" name="login" value="1">Войти</button></form></section>
<?php else: ?>
<header class="top"><div><h1>Игромир · Deploy</h1><div class="muted">Репозиторий <?=h($config['github_owner'].'/'.$config['github_repo'])?> · активная ветка: <?=h($selectedBranch)?></div></div><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><button class="btn secondary" name="logout" value="1">Выйти</button></form></header>
<?php if ($notice): ?><div class="notice"><?=h($notice)?></div><?php endif; ?><?php if ($error): ?><div class="error"><?=h($error)?></div><?php endif; ?>
<section class="panel"><h2>Источник публикации</h2><form method="post" class="actions" style="margin-top:0"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input class="input" style="max-width:420px;margin:0" name="branch" list="branch-options" value="<?=h($selectedBranch)?>" placeholder="Введите или найдите название ветки" autocomplete="off" required><datalist id="branch-options"><?php foreach($branches as $branchOption): ?><option value="<?=h($branchOption)?>"><?php endforeach; ?></datalist><button class="btn secondary" name="choose_branch" value="1">Выбрать ветку</button></form><p class="muted">Публикация будет загружать файлы из выбранной ветки. История публикаций каждой ветки хранится отдельно.</p></section><section class="panel"><h2>Состояние публикации · <?=h($selectedBranch)?></h2><?php $savedState=stateForBranch(stateRead($storage), $selectedBranch, $defaultBranch); ?><p class="muted">Последняя полностью опубликованная версия: <?=h(!empty($savedState['deployed_at']) ? date('d.m.Y H:i', strtotime((string)$savedState['deployed_at'])) : (!empty($savedState['initialized_at']) ? 'исходная точка от '.date('d.m.Y H:i', strtotime((string)$savedState['initialized_at'])) : 'ещё не задана'))?></p><?php if (!empty($savedState['deployed_commit'])): ?><p class="muted">Коммит: <code><?=h(substr((string)$savedState['deployed_commit'],0,12))?></code></p><?php endif; ?><?php if (!empty($savedState['pending_paths'])): ?><p class="muted">Ожидают публикации: <?=count((array)$savedState['pending_paths'])?> файлов.</p><?php endif; ?></section><section class="panel"><h2>Проверка GitHub</h2><p class="muted">Сравнение с последней полностью опубликованной версией. Удаления отображаются, но автоматически не выполняются.</p><p><a class="btn secondary" style="display:inline-block;text-decoration:none" href="diff.php">Открыть отдельную страницу «Изменения»</a></p><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><button class="btn" name="scan" value="1">Проверить изменения</button></form></section>
<?php if ($changes): ?><section class="panel"><h2>Изменения · <?=count($changes)?></h2><p class="muted"><?php $counts=['added'=>0,'modified'=>0,'removed'=>0]; foreach($changes as $cf){$k=$cf['status'];if(isset($counts[$k]))$counts[$k]++;} ?>Новых: <?=$counts['added']?> · Изменённых: <?=$counts['modified']?> · Удалённых: <?=$counts['removed']?></p><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><div class="file"><label><input type="checkbox" id="all"> Выбрать все</label></div>
<?php foreach ($changes as $i=>$f): $status=$f['status']; ?><label class="file"><input type="checkbox" name="paths[]" value="<?=h($f['path'])?>" <?= $status==='removed'?'disabled':'' ?>><span style="flex:1"><code><?=h($f['path'])?></code><div class="muted">Путь на хостинге: <code><?=h((string)($f['target_path']??deploymentPath((string)$f['path'])??'—'))?></code></div><div class="muted">+<?= (int)($f['additions']??0) ?> / −<?= (int)($f['deletions']??0) ?> строк · всего <?= (int)$f['changes'] ?></div><div class="muted">На хостинге: <?=($f['host_exists']===true?'есть':($f['host_exists']===false?'нет':($gatewayReady?'не удалось проверить':'шлюз не настроен')))?> · размер: <?=h(fmtBytes($f['host_bytes']??null))?><?php if($status!=='removed'): ?> · GitHub: <?=h(fmtBytes($f['github_bytes']??null))?><?php endif; ?><?php if($f['host_exists']===true && $f['host_bytes']!==null && $f['github_bytes']!==null): ?> · <?=((int)$f['host_bytes']===(int)$f['github_bytes']?'размеры совпадают':'размеры различаются')?><?php endif; ?></div></span><span class="tag <?= $status==='added'?'added':($status==='removed'?'removed':'') ?>"><?=h($status==='added'?'новый':($status==='removed'?'удалён в GitHub':'изменён'))?></span></label><?php endforeach; ?>
<?php if (count(array_filter($changes, fn($f) => $f['status'] === 'removed')) > 0): ?><label class="file"><input type="checkbox" name="acknowledge_removed" value="1" required><span>Подтверждаю: удалённые в GitHub файлы останутся на сайте и не будут удалены.</span></label><?php endif; ?>
<div class="actions"><button class="btn" name="deploy" value="1" onclick="return confirm('Создать резервные копии и опубликовать выбранные файлы?')">Опубликовать выбранные</button></div></form></section><?php endif; ?>
<?php if (!empty($_SESSION['deploy_results'])): ?><section class="panel"><h2>Результат последней публикации</h2><?php foreach ($_SESSION['deploy_results'] as $r): ?><div class="file"><span style="flex:1"><code><?=h((string)$r['path'])?></code><div class="muted">Путь на хостинге: <code><?=h((string)($r['target_path']??'—'))?></code></div><div class="muted"><?=number_format((int)$r['bytes'],0,',',' ')?> байт · <?=!empty($r['backup'])?'резервная копия создана':'новый файл, копия не требовалась'?></div></span><span class="tag added">готово</span></div><?php endforeach; ?></section><?php endif; ?>
<section class="panel"><h2>Безопасность</h2><p class="muted">Корень сайта: <?=h($siteRoot !== '' ? $siteRoot : 'не указан')?>. Шлюз: <?= $gatewayReady ? 'настроен' : 'не настроен' ?>. Резервные копии создаются на основном сайте. Удалённые файлы не удаляются.</p><p class="muted">Журнал: storage/deploy.log</p></section>
<?php endif; ?></main><script>const all=document.getElementById('all');if(all){all.addEventListener('change',()=>document.querySelectorAll('input[name="paths[]"]:not(:disabled)').forEach(x=>x.checked=all.checked));}</script></body></html>
