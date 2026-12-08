<?php

namespace App\Triage\Baseline;

use App\Triage\Classification\Classification;

/**
 * The dumb baseline: keyword rules a team might write in an afternoon.
 *
 * It exists for two reasons. It's what the AI is measured against, so the
 * eval says whether the models earn their cost. And it's the fallback when
 * there's no API key, the daily budget is spent, or a model's answer fails
 * validation twice.
 */
final class RuleClassifier
{
    private const CATEGORY_RULES = [
        'spam' => '/\b(casino|crypto|bitcoin|seo services|backlinks?|guest post|viagra|forex|loan offer|click here to claim|earn \$?\d+ a day)\b/i',
        'security' => '/\b(vulnerab\w*|xss|sql injection|exploit\w*|hacked|breach\w*|leak\w*|exposed|phishing|suspicious (login|activity)|someone (else )?logged in|csrf|security|other (studios?|people)\'?s? (data|members))\b/i',
        'data_request' => '/\b(gdpr|delete (my|all|our) (data|account|details)|data export|export (my|all) (data|details)|right to be forgotten|subject access|erase my)\b/i',
        'incident' => '/\b(down for everyone|outage|site is down|is down|nobody can|no one can|all (of our |the )?(studios|members|users|customers)|everyone|completely broken|not loading for anyone|502|503|504)\b/i',
        'access' => '/\b(give .* access|grant access|access to|permission|add (a )?(new )?staff|remove (a )?staff|change (their|her|his|my) role|make .* (an )?admin|locked out|invite)\b/i',
        'feature_request' => '/\b(would be (great|nice|helpful|good)|feature request|could you add|can you add|please add|wish (list|there was)|suggestion|it would help if|any plans to|would love)\b/i',
        'question' => '/\b(how do i|how can i|how do we|is there a way|where do i|where can i|what does|is it possible)\b/i',
    ];

    private const COMPONENT_WORDS = [
        'auth' => ['login', 'log in', 'logging in', 'sign in', 'signin', 'password', '2fa', 'two-factor', 'verification code', 'sso', 'locked out', 'reset link'],
        'bookings' => ['book', 'booking', 'bookings', 'class', 'classes', 'waitlist', 'wait list', 'schedule', 'capacity', 'spot', 'spots', 'cancel', 'recurring'],
        'payments' => ['pay', 'payment', 'payments', 'charge', 'charged', 'refund', 'card', 'payout', 'payouts', 'invoice', 'vat', 'membership', 'pass', 'billing', 'declined'],
        'notifications' => ['email', 'emails', 'sms', 'text message', 'reminder', 'reminders', 'confirmation', 'unsubscribe', 'newsletter', 'template'],
        'studio_dashboard' => ['dashboard', 'check-in', 'check in', 'timetable', 'member list', 'settings', 'admin', 'front desk'],
        'member_app' => ['app', 'phone', 'iphone', 'android', 'mobile', 'ios', 'safari', 'screen', 'tap', 'button'],
        'integrations' => ['api', 'webhook', 'webhooks', 'zapier', 'calendar', 'google calendar', 'ical', 'widget', 'embed', 'xero', 'integration', 'sync'],
        'reporting' => ['report', 'reports', 'export', 'csv', 'attendance', 'revenue', 'figures', 'numbers'],
        'infrastructure' => ['slow', 'outage', 'down', 'loading', 'timeout', 'timing out', '500', '502', '503', 'everything', 'whole site'],
    ];

    private const URGENT = '/\b(everyone|all (of our |the )?(studios|members|users)|nobody can|no one can|outage|is down|data (breach|leak)|exposed|hacked|charged (twice|double|multiple)|double charged|lost (all|our)|urgent|asap|emergency)\b/i';

    private const BLOCKING = '/\b(can\'?t|cannot|unable|failed|failing|fails|not working|doesn\'?t work|broken|declined|error|stuck|missing|wrong|lost|won\'?t)\b/i';

    private const MINOR = '/\b(typo|cosmetic|alignment|misaligned|colou?r|font|spacing|minor|small thing|not a big deal|when you get a chance)\b/i';

    /** @param list<array{key: string, similarity: float}> $candidates */
    public function classify(string $title, string $body, array $candidates = []): Classification
    {
        $text = $title."\n".$body;

        $category = 'bug';
        foreach (self::CATEGORY_RULES as $name => $pattern) {
            if (preg_match($pattern, $text)) {
                $category = $name;
                break;
            }
        }

        $component = $this->component($text, $category);
        $priority = $this->priority($text, $category);

        $duplicate = null;
        $duplicateConfidence = 0.0;
        if ($candidates && $candidates[0]['similarity'] >= 0.35) {
            $duplicate = $candidates[0]['key'];
            $duplicateConfidence = round(min(0.9, $candidates[0]['similarity'] + 0.3), 2);
        }

        return new Classification(
            category: $category,
            component: $component,
            priority: $priority,
            summary: mb_strimwidth(trim($title), 0, 120, '…'),
            confidence: 0.5,
            duplicateOf: $duplicate,
            duplicateConfidence: $duplicateConfidence,
            needsInvestigation: in_array($priority, ['P1', 'P2'], true) || in_array($category, ['incident', 'security'], true),
            reasons: ['Keyword rules (baseline).'],
            source: 'baseline',
        );
    }

    private function component(string $text, string $category): string
    {
        $lower = mb_strtolower($text);
        $scores = [];
        foreach (self::COMPONENT_WORDS as $component => $words) {
            $scores[$component] = 0;
            foreach ($words as $word) {
                $scores[$component] += preg_match_all('/\b'.preg_quote($word, '/').'\b/', $lower);
            }
        }
        arsort($scores);
        $best = array_key_first($scores);

        if ($scores[$best] === 0) {
            return match ($category) {
                'incident' => 'infrastructure',
                'access', 'security' => 'auth',
                'data_request' => 'reporting',
                default => 'studio_dashboard',
            };
        }

        return $best;
    }

    private function priority(string $text, string $category): string
    {
        if (in_array($category, ['spam', 'feature_request', 'question'], true)) {
            return 'P4';
        }
        if ($category === 'incident' || preg_match(self::URGENT, $text)) {
            return 'P1';
        }
        if (preg_match(self::MINOR, $text)) {
            return 'P4';
        }
        if ($category === 'security' || preg_match(self::BLOCKING, $text)) {
            return 'P2';
        }

        return 'P3';
    }
}
