<?php
// General helpers: escaping, URLs, redirects, flash messages, input and page layout.

/** Escape a value for HTML output. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Web path of the app root, so links work whether the app sits at / or in a subfolder. */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
        $appRoot = realpath(APP_ROOT) ?: APP_ROOT;
        $base = '';
        if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
            $base = str_replace('\\', '/', substr($appRoot, strlen($docRoot)));
        }
        $base = rtrim($base, '/');
    }
    return $base;
}

/** Build a URL to a page inside the app, with optional query parameters. */
function url(string $path = '', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    if ($query) {
        $u .= '?' . http_build_query($query);
    }
    return $u;
}

function redirect(string $path, array $query = []): void
{
    header('Location: ' . url($path, $query));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

// ---------- Flash messages (shown once on the next page) ----------

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function render_flashes(): string
{
    $html = '';
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $html .= '<div class="alert alert-' . e($f['type']) . '">' . e($f['message']) . '</div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

// ---------- Input ----------

/** Trimmed string from POST (or GET when $source = $_GET). */
function input_str(string $key, ?array $source = null): string
{
    $source = $source ?? $_POST;
    $v = $source[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/** Positive integer from GET/POST, or null. */
function input_int(string $key, ?array $source = null): ?int
{
    $source = $source ?? $_GET;
    $v = filter_var($source[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $v === false ? null : $v;
}

/** Array of unique positive integers from a multi-value field such as players[]. */
function input_int_list(string $key, ?array $source = null): array
{
    $source = $source ?? $_POST;
    $raw = $source[$key] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $v) {
        $i = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($i !== false) {
            $out[$i] = $i;
        }
    }
    return array_values($out);
}

/** Array of strings from a multi-value field, kept only if in $allowed. */
function input_allowed_list(string $key, array $allowed, ?array $source = null): array
{
    $source = $source ?? $_POST;
    $raw = $source[$key] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    return array_values(array_unique(array_filter($raw, fn($v) => is_string($v) && in_array($v, $allowed, true))));
}

/** True if the raw submission repeated a value (used to reject duplicate selections). */
function has_duplicates(string $key, ?array $source = null): bool
{
    $source = $source ?? $_POST;
    $raw = $source[$key] ?? [];
    return is_array($raw) && count($raw) !== count(array_unique($raw));
}

function str_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

/** Inline error message for a form field. */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="field-error">' . e($errors[$field]) . '</div>' : '';
}

// ---------- Layout ----------

function page_header(string $title): void
{
    $pageTitle = $title;
    require APP_ROOT . '/includes/header.php';
}

function page_footer(): void
{
    require APP_ROOT . '/includes/footer.php';
}

/** Render an error page inside the site layout and stop. */
function error_page(int $code, string $title, string $message): void
{
    http_response_code($code);
    page_header($title);
    echo '<div class="card narrow"><h2>' . e($title) . '</h2><p>' . e($message) . '</p>'
        . '<p><a class="btn btn-secondary" href="' . e(url('index.php')) . '">Back to Home</a></p></div>';
    page_footer();
    exit;
}

function not_found(string $what = 'Page'): void
{
    error_page(404, $what . ' not found', 'It may have been deleted, or you may not have access to it.');
}

function fmt_date(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    $t = strtotime($dt . ' UTC');
    return $t ? date('M j, Y g:i A', $t) : $dt;
}

/** 1 → 1st, 2 → 2nd, 11 → 11th, 23 → 23rd */
function ordinal(int $n): string
{
    $suffix = ($n % 100 >= 11 && $n % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
    return $n . $suffix;
}
