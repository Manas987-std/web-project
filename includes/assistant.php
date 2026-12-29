<?php // Course Term Project version 16122026
/*
 * Help assistant. It answers only from the approved guide kb/hostel_guide.md: it never reads student records
 * and cannot change anything. It is a simple keyword search written in PHP (no AI service, no libraries).
 * Each guide section is marked {all|student|staff|admin} so students never see staff or admin procedures.
 */

const KB_FILE = APP_ROOT . '/kb/hostel_guide.md';
const KB_LEVEL = ['STUDENT' => ['all', 'student'], 'STAFF' => ['all', 'student', 'staff'], 'ADMIN' => ['all', 'student', 'staff', 'admin']];
const KB_STOP = ['the', 'and', 'how', 'what', 'can', 'does', 'for', 'with', 'are', 'you', 'this', 'that', 'from', 'have', 'not', 'when', 'where', 'who',
    'why', 'which', 'about', 'into', 'your', 'will', 'would', 'should', 'could', 'was', 'were', 'has', 'had', 'its', 'our'];

function kb_stem(string $w): string
{
    foreach (['ing', 'ed', 'es', 's'] as $s) {
        if (str_ends_with($w, $s) && strlen($w) - strlen($s) >= 3) return substr($w, 0, -strlen($s));
    }
    return $w;
}

/** The set of meaningful word stems in a text. */
function kb_tokens(string $t): array
{
    preg_match_all('/[a-z]{3,}/', strtolower($t), $m);
    $out = [];
    foreach ($m[0] as $w) if (!in_array($w, KB_STOP, true)) $out[kb_stem($w)] = true;
    return $out;
}

function kb_sections(): array
{
    $txt = (string) @file_get_contents(KB_FILE);
    preg_match_all('/^## (.+?)\s*\{(all|student|staff|admin)\}\s*\n(.*?)(?=^## |\z)/sm', $txt, $m, PREG_SET_ORDER);
    return array_map(fn($x) => ['title' => $x[1], 'aud' => $x[2], 'body' => trim($x[3])], $m);
}

function kb_search(string $question, string $role, int $k = 3): array
{
    $qt = kb_tokens($question);
    $res = [];
    foreach (kb_sections() as $s) {
        if (!in_array($s['aud'], KB_LEVEL[$role], true)) continue;     // audience filter
        $title = kb_tokens($s['title']);
        $all = kb_tokens($s['title'] . ' ' . $s['body']);
        $score = 0;
        foreach ($qt as $w => $_) if (isset($all[$w])) $score += isset($title[$w]) ? 2 : 1;
        if ($score >= 2) $res[] = [$score, $s];
    }
    usort($res, fn($a, $b) => $b[0] <=> $a[0]);
    return array_map(fn($x) => $x[1], array_slice($res, 0, $k));
}

function api_assistant_status(): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    send_json(['enabled' => true, 'configured' => false, 'model_online' => false]);
}

function api_assistant(): void
{
    need('ADMIN', 'STAFF', 'STUDENT');
    if (limited('assistant' . uid(), 20, 60)) throw new ApiError('Too many questions. Please wait a minute.', 429);
    $qn = trim(is_scalar(body()['question'] ?? null) ? (string) body()['question'] : '');
    if (mb_strlen($qn) < 3 || mb_strlen($qn) > 500) throw new ApiError('Please type a question of 3 to 500 characters.');
    $ex = kb_search($qn, role());
    if (!$ex) {
        $mode = 'no_match';
        $out = ['answer' => 'I could not find this in the approved hostel documentation. Please contact the hostel office. I cannot look up personal records, balances or rooms.', 'sources' => []];
    } else {
        $mode = 'documentation';
        $out = ['answer' => implode("\n\n", array_map(fn($s) => $s['title'] . "\n" . $s['body'], $ex)),
                'sources' => array_column($ex, 'title'),
                'label' => 'Taken directly from the hostel documentation.'];
    }
    audit('assistant_query', $mode);      // the question text is deliberately not stored
    send_json(['mode' => $mode] + $out);
}
