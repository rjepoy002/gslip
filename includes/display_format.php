<?php
// Presentation only. Call before HTML escaping or CSV serialization, never on input.
function formatRequestedBy(?string $value): string
{
    return mb_strtoupper($value ?? '', 'UTF-8');
}

function formatListingProperCase(?string $value): string
{
    $first = true;
    $connectors = ['at','of','in','on','to','for','and','the'];
    $acronyms = ['ICT','GPS','PALECO','GSLIP','ASOD','ANOD','ISD','NGCP','NPC','DOE','DENR','DPWH','LGU','GIS','CCTV','IT','SCADA'];
    return preg_replace_callback('/[\p{L}]{1,8}[-\/]\d[\p{L}\p{N}\/-]*|[\p{L}\p{M}\p{N}]+/u',
        static function (array $match) use (&$first, $connectors, $acronyms): string {
            $word = $match[0];
            $upper = mb_strtoupper($word, 'UTF-8');
            $lower = mb_strtolower($word, 'UTF-8');
            $initial = $first;
            if (preg_match('/\p{L}/u', $word)) $first = false;
            // Keep identifiers such as R-001, 13KV and AB12 exactly as entered.
            if (preg_match('/\p{N}/u', $word)) return $word;
            if (in_array($upper, $acronyms, true)) return $upper;
            if (!$initial && in_array($lower, $connectors, true)) return $lower;
            return mb_convert_case($word, MB_CASE_TITLE, 'UTF-8');
        }, $value ?? '') ?? '';
}

function formatPurpose(?string $value, ?string $transactionType = null, bool $properCase = true): string
{
    $suffix = '(ADVANCE WITHDRAWAL)';
    if ($transactionType === 'advance' && preg_match('/\(ADVANCE WITHDRAWAL\)\s*$/iD', $value ?? '')) {
        $value = rtrim(substr(rtrim($value), 0, -strlen($suffix)));
    }
    $display = $properCase ? formatListingProperCase($value) : ($value ?? '');
    return $transactionType === 'advance' ? ltrim(rtrim($display) . ' ' . $suffix) : $display;
}

function formatRoute(?string $value): string
{
    return formatListingProperCase($value);
}

function advanceWithdrawalRowClass(?string $transactionType): string
{
    return $transactionType === 'advance' ? ' advance-withdrawal-row' : '';
}

function gasSlipQueueEmptyState(string $queue, int $total, bool $showGroups, bool $failed, bool $filtered = false): string
{
    if ($failed) return gasSlipEmptyState('error');
    if ($total > 0) return gasSlipEmptyState('page');
    if ($showGroups && !empty($_GET['bulk_group'])) {
        return gasSlipEmptyState($filtered ? 'filtered-group' : 'group');
    }
    return gasSlipEmptyState($filtered ? 'filtered' : $queue);
}

function gasSlipEmptyState(string $context): string
{
    [$title, $description] = match ($context) {
        'pending' => ['No pending gas slips', 'Gas slips awaiting action will appear here.'],
        'recommended' => ['No recommended gas slips', 'Gas slips awaiting final approval will appear here.'],
        'approved' => ['No approved gas slips', 'Gas slips will appear here once approved.'],
        'filtered' => ['No matching gas slips', 'Try a different search or adjust the date and print filters.'],
        'group' => ['No gas slips in this group', 'Switch groups or choose All Gas Slips to see other requests.'],
        'filtered-group' => ['No matches in this group', 'Adjust your filters or choose All Gas Slips.'],
        'draft' => ['No draft gas slips', 'Withdrawn gas slips will appear here when available for editing and resubmission.'],
        'recent' => ['No recent gas slips', 'Your latest gas slip activity will appear here.'],
        'report' => ['No gas slips in this period', 'Choose a different date range to review other records.'],
        'monitoring' => ['No approved or printed gas slips', 'Try a different search or change the reporting period or filters.'],
        'issuance' => ['No gas slips issued', 'Gas slips created for your area will appear here.'],
        'search' => ['No matching gas slips', 'Try another search or clear the search box.'],
        'page' => ['No gas slips on this page', 'Use the page numbers below to return to available records.'],
        'error' => ['Unable to load gas slips', 'Refresh the page to try again.'],
    };
    $error = $context === 'error';
    $icon = $error ? 'fa-solid fa-circle-exclamation' : 'fa-regular fa-file-lines';
    return '<div class="slip-empty" role="' . ($error ? 'alert' : 'status') . '">'
        . '<i class="' . $icon . '" aria-hidden="true"></i>'
        . '<h3>' . htmlspecialchars($title) . '</h3><p>' . htmlspecialchars($description) . '</p></div>';
}

function gasSlipListSummary(array $row): string
{
    $text = static fn($s) => htmlspecialchars(trim((string)$s) === '' ? '—' : $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $date = $row['validity_until'] ?? '';
    $shortDate = preg_match('/^\d{2}(\d{2})-(\d{2})-(\d{2})$/D', $date, $parts)
        ? "$parts[2]/$parts[3]/$parts[1]" : '—';
    $label = ($row['transaction_type'] ?? '') === 'advance' ? 'Fuel claimed' : 'Valid until';
    $model = trim(($row['brand'] ?? '') . ' ' . ($row['model'] ?? ''));
    return '<span class="slip-list-summary">'
        . '<span class="slip-list-line"><span class="slip-list-plate">' . $text($row['plate_no'] ?? '') . '</span> · '
        . '<span class="slip-list-model">' . $text($model) . '</span> · '
        . '<span title="' . $label . '">' . $shortDate . '</span></span>'
        . '<span class="slip-list-line"><span class="slip-list-requester">' . $text($row['requested_by'] ?? '') . '</span> · '
        . '<span class="slip-list-purpose">' . $text($row['purpose'] ?? '') . '</span></span>'
        . '<i class="fas fa-chevron-right" aria-hidden="true"></i></span>';
}

function advanceWithdrawalTag(?string $transactionType): string
{
    if ($transactionType !== 'advance') {
        return '';
    }

    return '<button type="button" class="badge ms-1 no-modal advance-withdrawal-tag"'
        . ' aria-label="Advance Fuel Withdrawal — Fuel already claimed. Do not claim again.">A</button>';
}
