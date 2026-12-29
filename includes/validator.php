<?php // Course Term Project version 16122026
/*
 * SERVER-SIDE VALIDATION. One table of rules ($RULES) is used in two places:
 *   1. here on the server, on every request (the real protection), and
 *   2. in the browser: GET api/rules sends the same table to static/js/validate.js for instant feedback.
 * The regular expressions work both in PHP (preg_match) and in JavaScript (RegExp).
 */

const RULES = [
    // identity
    'username'    => ['label' => 'Username', 'kind' => 'text', 'min' => 3, 'max' => 30, 'pattern' => '^[A-Za-z0-9_.]+$',
                      'msg' => 'Use 3–30 letters, digits, dots or underscores (no spaces).'],
    'full_name'   => ['label' => 'Full name', 'kind' => 'text', 'min' => 3, 'max' => 80, 'pattern' => "^[A-Za-z][A-Za-z .'-]*$",
                      'msg' => 'Use letters, spaces, dots, apostrophes or hyphens (3–80 characters).'],
    'email'       => ['label' => 'Email', 'kind' => 'email', 'max' => 120, 'pattern' => '^[^@\s]+@[^@\s]+\.[A-Za-z]{2,}$',
                      'msg' => 'Enter a valid email address, e.g. name@uos.edu.pk.'],
    'phone'       => ['label' => 'Contact number', 'kind' => 'tel', 'pattern' => '^(03[0-9]{2}-?[0-9]{7}|\+923[0-9]{9})$',
                      'msg' => 'Use a Pakistani mobile number: 03XX-XXXXXXX or +923XXXXXXXXX.'],
    'roll_no'     => ['label' => 'Roll / registration no.', 'kind' => 'text', 'min' => 3, 'max' => 30, 'pattern' => '^[A-Za-z0-9][A-Za-z0-9/-]*$',
                      'msg' => "Use letters, digits, '-' or '/' (3–30 characters), e.g. BSCS-2023-045."],
    'password'    => ['label' => 'Password', 'kind' => 'password', 'min' => 10, 'max' => 128,
                      'msg' => 'Use 10+ characters with an upper-case letter, a lower-case letter and a digit.'],
    'gender'      => ['label' => 'Gender', 'kind' => 'choice', 'choices' => ['Male', 'Female', 'Other']],
    'department'  => ['label' => 'Department', 'kind' => 'text', 'max' => 80, 'pattern' => "^[A-Za-z0-9 &.,()'-]*$",
                      'msg' => 'Use letters, digits and basic punctuation (max 80 characters).'],
    'invite_code' => ['label' => 'Invitation code', 'kind' => 'text', 'min' => 12, 'max' => 12, 'pattern' => '^[A-Fa-f0-9]{12}$',
                      'msg' => 'The invitation code has 12 characters (0–9, A–F).'],
    // rooms
    'room_code'   => ['label' => 'Room code', 'kind' => 'text', 'min' => 1, 'max' => 10, 'pattern' => '^[A-Za-z0-9-]+$',
                      'msg' => "Use 1–10 letters, digits or '-', e.g. A-101."],
    'building'    => ['label' => 'Building / block', 'kind' => 'text', 'max' => 30, 'pattern' => '^[A-Za-z0-9 -]*$',
                      'msg' => "Use letters, digits, spaces or '-' (max 30)."],
    'floor'       => ['label' => 'Floor', 'kind' => 'int', 'minv' => 0, 'maxv' => 20, 'msg' => 'Floor must be a whole number from 0 to 20.'],
    'room_type'   => ['label' => 'Type', 'kind' => 'choice', 'choices' => ['Single', 'Double', 'Triple', 'Quad', 'Dormitory']],
    'capacity'    => ['label' => 'Capacity (beds)', 'kind' => 'int', 'minv' => 1, 'maxv' => 12, 'msg' => 'Capacity must be a whole number from 1 to 12.'],
    'notes'       => ['label' => 'Notes', 'kind' => 'text', 'max' => 300, 'msg' => 'Keep notes under 300 characters.'],
    // dates
    'date'        => ['label' => 'Date', 'kind' => 'date', 'msg' => 'Enter a valid date.'],
    'admission_date' => ['label' => 'Admission date', 'kind' => 'date', 'after' => '2000-01-01', 'no_future' => true,
                         'msg' => 'Admission date cannot be in the future or before 2000.'],
    // money
    'rate'        => ['label' => 'Rate (Rs.)', 'kind' => 'money', 'minv' => 0, 'maxv' => 5000, 'msg' => 'Enter a rate from Rs. 0 to Rs. 5,000 (max 2 decimals).'],
    'amount'      => ['label' => 'Amount (Rs.)', 'kind' => 'money', 'minv' => 1, 'maxv' => 1000000, 'msg' => 'Enter an amount from Rs. 1 to Rs. 1,000,000 (max 2 decimals).'],
    'adjustment'  => ['label' => 'Amount (Rs.)', 'kind' => 'money', 'minv' => -100000, 'maxv' => 100000, 'nonzero' => true,
                      'msg' => 'Enter a non-zero amount between -100,000 and 100,000 (negative = credit).'],
    'method'      => ['label' => 'Method', 'kind' => 'choice', 'choices' => ['Bank transfer', 'Cash at office', 'Bank deposit slip', 'Cheque', 'Online banking']],
    'reference'   => ['label' => 'Bank / receipt reference', 'kind' => 'text', 'min' => 3, 'max' => 40, 'pattern' => '^[A-Za-z0-9/#-]+$',
                      'msg' => "Use 3–40 letters, digits, '/', '#' or '-' (no spaces)."],
    'reason'      => ['label' => 'Reason', 'kind' => 'text', 'min' => 5, 'max' => 200, 'msg' => 'Give a reason of 5–200 characters.'],
    'period_name' => ['label' => 'Period name', 'kind' => 'text', 'min' => 3, 'max' => 40, 'pattern' => '^[A-Za-z0-9 -]+$',
                      'msg' => "Use 3–40 letters, digits, spaces or '-', e.g. November 2026."],
    // complaints / notes
    'subject'     => ['label' => 'Subject', 'kind' => 'text', 'min' => 5, 'max' => 150, 'msg' => 'Subject must be 5–150 characters.'],
    'description' => ['label' => 'Description', 'kind' => 'textarea', 'min' => 10, 'max' => 2000, 'msg' => 'Describe the problem in 10–2,000 characters.'],
    'note'        => ['label' => 'Note', 'kind' => 'textarea', 'min' => 5, 'max' => 300, 'msg' => 'Write 5–300 characters.'],
    'long_note'   => ['label' => 'Note', 'kind' => 'textarea', 'max' => 1000, 'msg' => 'Keep the note under 1,000 characters.'],
    'question'    => ['label' => 'Question', 'kind' => 'text', 'min' => 3, 'max' => 500, 'msg' => 'Type a question of 3–500 characters.'],
    'search'      => ['label' => 'Search', 'kind' => 'text', 'max' => 100, 'msg' => 'Search text is too long (max 100).'],
];
const STRONG = [['/[a-z]/', 'a lower-case letter'], ['/[A-Z]/', 'an upper-case letter'], ['/[0-9]/', 'a digit']];

/**
 * Collects field errors. Example:
 *     $v = new V($data);
 *     $name = $v->text('full_name');
 *     $v->done();    // throws ApiError (HTTP 400) listing every bad field
 */
class V
{
    public array $errors = [];
    private array $d;

    public function __construct($data)
    {
        $this->d = is_array($data) ? $data : [];
    }

    public function err(string $key, string $msg)
    {
        if (!isset($this->errors[$key])) $this->errors[$key] = $msg;
        return null;
    }

    private function rule(string $key, ?string $rule): array
    {
        return RULES[$rule ?? $key] ?? ['label' => ucfirst(str_replace('_', ' ', $key))];
    }

    /** The raw value: trimmed text, or the number / boolean / array as sent. */
    public function raw(string $key)
    {
        $v = $this->d[$key] ?? null;
        if ($v === null) return '';
        return is_string($v) ? trim($v) : $v;
    }

    private static function matches(string $pattern, string $v): bool
    {
        return preg_match('~' . $pattern . '~Du', $v) === 1;   // D: "$" means the real end of the text
    }

    public function text(string $key, ?string $rule = null, bool $required = true, bool $upper = false)
    {
        $r = $this->rule($key, $rule);
        $v = $this->raw($key);
        if (is_array($v) || is_bool($v)) return $this->err($key, ($r['msg'] ?? null) ?: "{$r['label']} is not valid.");
        $v = trim((string) $v);
        if ($v === '') return $required ? $this->err($key, "{$r['label']} is required.") : '';
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)) return $this->err($key, "{$r['label']} contains invalid characters.");
        if (!mb_check_encoding($v, 'UTF-8')) return $this->err($key, "{$r['label']} contains invalid characters.");
        $len = mb_strlen($v);
        if ($len < ($r['min'] ?? 0) || $len > ($r['max'] ?? 10000)) return $this->err($key, $r['msg'] ?? "{$r['label']} has the wrong length.");
        if (isset($r['pattern']) && !self::matches($r['pattern'], $v)) return $this->err($key, $r['msg']);
        return $upper ? strtoupper($v) : $v;
    }

    public function email(string $key = 'email', bool $required = true)
    {
        $v = $this->text($key, 'email', $required);
        return $v ? strtolower($v) : $v;
    }

    public function phone(string $key = 'phone', bool $required = false)
    {
        return $this->text($key, 'phone', $required);
    }

    public function password(string $key = 'password', ?string $username = null, ?string $confirmKey = null)
    {
        $r = RULES['password'];
        $v = $this->d[$key] ?? '';
        if (!is_string($v) || $v === '') return $this->err($key, 'Password is required.');
        $len = mb_strlen($v);
        if ($len < $r['min'] || $len > $r['max']) return $this->err($key, $r['msg']);
        $missing = [];
        foreach (STRONG as [$p, $name]) if (!preg_match($p, $v)) $missing[] = $name;
        if ($missing) return $this->err($key, 'Password needs ' . implode(', ', $missing) . '.');
        if ($username && strlen($username) >= 3 && stripos($v, $username) !== false) return $this->err($key, 'Password must not contain your username.');
        if ($confirmKey !== null && $v !== (string) ($this->d[$confirmKey] ?? '')) $this->err($confirmKey, 'Passwords do not match.');
        return $v;
    }

    public function choice(string $key, ?string $rule = null, bool $required = true, ?array $choices = null)
    {
        $r = $this->rule($key, $rule);
        $v = $this->raw($key);
        if (is_array($v)) return $this->err($key, "Choose a valid " . strtolower($r['label']) . ".");
        $v = (string) $v;
        if ($v === '') return $required ? $this->err($key, "{$r['label']} is required.") : null;
        if (!in_array($v, $choices ?? ($r['choices'] ?? []), true)) return $this->err($key, 'Choose a valid ' . strtolower($r['label']) . '.');
        return $v;
    }

    public function integer(string $key, ?string $rule = null, bool $required = true)
    {
        $r = $this->rule($key, $rule);
        $v = $this->raw($key);
        if ($v === '' || $v === null) return $required ? $this->err($key, "{$r['label']} is required.") : null;
        if (is_bool($v) || is_array($v) || strlen((string) $v) > 15) return $this->err($key, $r['msg']);
        if (is_float($v) && floor($v) == $v && is_finite($v)) $v = (int) $v;
        if (!is_int($v) && !preg_match('/^-?\d+(\.0+)?$/', (string) $v)) return $this->err($key, $r['msg']);
        $n = (int) $v;
        if ($n < ($r['minv'] ?? -1e9) || $n > ($r['maxv'] ?? 1e9)) return $this->err($key, $r['msg']);
        return $n;
    }

    /** Rupees in, whole paisa out (Rs. 150.50 -> 15050). Rejects NaN, Infinity, 3+ decimals and out-of-range values. */
    public function money(string $key, ?string $rule = null, bool $required = true)
    {
        $r = $this->rule($key, $rule);
        $v = $this->raw($key);
        if ($v === '' || $v === null) return $required ? $this->err($key, "{$r['label']} is required.") : null;
        if (is_bool($v) || is_array($v)) return $this->err($key, $r['msg']);
        if (is_float($v)) $v = rtrim(rtrim(sprintf('%.6F', $v), '0'), '.');
        $s = str_replace(',', '', trim((string) $v));
        if (strlen($s) > 15 || !preg_match('/^-?\d+(\.\d{1,2})?$/', $s)) return $this->err($key, $r['msg']);
        $rup = (float) $s;
        if ($rup < ($r['minv'] ?? -1e9) || $rup > ($r['maxv'] ?? 1e9) || (!empty($r['nonzero']) && $rup == 0)) return $this->err($key, $r['msg']);
        $neg = $s[0] === '-';
        [$whole, $frac] = array_pad(explode('.', ltrim($s, '-')), 2, '');
        $p = (int) $whole * 100 + (int) substr($frac . '00', 0, 2);
        return $neg ? -$p : $p;
    }

    /** A YYYY-MM-DD date. Returns the date text or null. */
    public function date(string $key, ?string $rule = null, bool $required = true, bool $notFuture = false, ?string $after = null, ?string $label = null)
    {
        $r = isset(RULES[$rule ?? $key]) ? RULES[$rule ?? $key] : RULES['date'];
        $lab = $label ?? (isset(RULES[$rule ?? $key]) ? $r['label'] : ucfirst(str_replace('_', ' ', $key)));
        $v = $this->raw($key);
        if (is_array($v)) return $this->err($key, "$lab must be a valid date (YYYY-MM-DD).");
        $v = (string) $v;
        if ($v === '') return $required ? $this->err($key, "$lab is required.") : null;
        $d = DateTime::createFromFormat('!Y-m-d', $v);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !$d || $d->format('Y-m-d') !== $v) return $this->err($key, "$lab must be a valid date (YYYY-MM-DD).");
        if (($notFuture || !empty($r['no_future'])) && $v > today_pk()) return $this->err($key, "$lab cannot be in the future.");
        $lo = $after ?? ($r['after'] ?? null);
        if ($lo && $v < $lo) return $this->err($key, ($r['msg'] ?? null) && isset($r['after']) ? $r['msg'] : "$lab is too early.");
        if ((int) substr($v, 0, 4) > 2100) return $this->err($key, "$lab is too far in the future.");
        return $v;
    }

    public function done(): void
    {
        if ($this->errors) {
            $first = reset($this->errors);
            $msg = count($this->errors) === 1 ? $first : 'Please correct ' . count($this->errors) . " fields. $first";
            throw new ApiError($msg, 400, $this->errors);
        }
    }
}

/** Days between two YYYY-MM-DD dates. */
function days_between(string $a, string $b): int
{
    return (int) (new DateTime($a))->diff(new DateTime($b))->format('%r%a');
}
