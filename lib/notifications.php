<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Email notifications: the outbox, the subscriber list, and the dispatcher.
//
// Outbox. Code that should send email (an incident update, a monitor alert) writes a
// row to notification_queue inside its own transaction. If that transaction rolls
// back, no mail is sent for it. send-notifications.php sends the rows later and
// retries failures with a growing delay.
//
// Subscribers. A visitor gives an address on the status page. We send a confirmation
// link, and only a confirmed address receives incident emails. Every email carries an
// unsubscribe link.
//
// Tokens are random and stored as they are, not hashed, because the unsubscribe link
// must be rebuilt from the database for each email. A token can only confirm or end
// one address's subscription, so it does not grant access to anything else.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/db_helpers.php';
require_once __DIR__ . '/mailer.php';

const NOTIFY_MAX_ATTEMPTS = 6;
const NOTIFY_MAX_BACKOFF_SECONDS = 14400;   // four hours
const SUBSCRIBE_COOLDOWN_SECONDS = 600;     // one confirmation per address every ten minutes
const SUBSCRIBE_CONFIRM_WINDOW_SECONDS = 604800; // a confirmation link works for a week
const SUBSCRIBER_EMAIL_MAX = 255;

/**
 * Pure. Seconds to wait before the next attempt, after $attempts failed attempts.
 * 1 minute, then 2, 4, 8 and so on, capped at four hours.
 */
function notificationBackoffSeconds(int $attempts): int
{
    $attempts = max(1, $attempts);
    return min(NOTIFY_MAX_BACKOFF_SECONDS, 60 * (2 ** min($attempts - 1, 20)));
}

/**
 * Pure. Turns a sanitized HTML update into plain text for email. Paragraph and line
 * breaks become newlines, and entities are decoded.
 */
function notificationPlainText(string $html): string
{
    $text = preg_replace('#<\s*br\s*/?>|</\s*p\s*>|</\s*li\s*>#i', "\n", $html);
    $text = html_entity_decode(strip_tags((string)$text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace("/[ \t]+\n/", "\n", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", (string)$text);
    return trim((string)$text);
}

/** Lowercases and trims an address for storage and comparison. */
function normalizeEmail(string $email): string
{
    return strtolower(trim($email));
}

/** Pure. True for an address that is well formed, short enough for the column, and single-line. */
function isPlausibleEmail(string $email): bool
{
    return strlen($email) <= SUBSCRIBER_EMAIL_MAX
        && !preg_match('/[\r\n]/', $email)
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Pure. True for a token made by newSubscriberToken(). */
function isSubscriberToken(string $token): bool
{
    return (bool)preg_match('/^[a-f0-9]{64}$/', $token);
}

/** A new random token for the confirm and unsubscribe links. */
function newSubscriberToken(): string
{
    return bin2hex(random_bytes(32));
}

/**
 * The site's public address without a trailing slash, from the site_url setting. Returns
 * '' when the setting is blank or is not an http(s) URL. Links in email need it.
 */
function siteBaseUrl(Db $db): string
{
    $url = rtrim(trim(getSetting($db, 'site_url')), '/');
    return preg_match('#^https?://[^\s]+$#i', $url) === 1 ? $url : '';
}

/** Adds one message to the outbox. Call it inside the transaction that causes the message. */
function queueNotification(Db $db, string $recipient, string $subject, string $body, int $now): void
{
    $db->insert('notification_queue', [
        'notification_recipient' => $recipient,
        'notification_subject' => mb_substr($subject, 0, 255),
        'notification_body' => $body,
        'notification_status' => 'PENDING',
        'notification_attempts' => 0,
        'notification_next_attempt' => $now,
        'notification_created' => $now,
    ], 'notification_id');
}

/**
 * Queues one email to every confirmed subscriber. Each email has its own unsubscribe
 * link. Returns how many were queued. Nothing is queued when the site has no public URL,
 * because the links in the email would not work.
 *
 * Call it inside the transaction that publishes the update.
 */
function queueSubscriberNotices(Db $db, string $subject, string $headline, string $bodyHtml, int $now): int
{
    $siteUrl = siteBaseUrl($db);
    if ($siteUrl === '') {
        return 0;
    }
    $recipients = $db->all('SELECT subscriber_email, subscriber_token FROM subscribers WHERE subscriber_confirmed IS NOT NULL AND subscriber_unsubscribed IS NULL');
    $text = notificationPlainText($bodyHtml);
    foreach ($recipients as $row) {
        $body = $headline . "\n\n" . $text . "\n\n"
            . 'Status page: ' . $siteUrl . "/\n\n"
            . "You are receiving this because you subscribed to updates.\n"
            . 'To stop, unsubscribe: ' . $siteUrl . '/unsubscribe.php?token=' . $row['subscriber_token'] . "\n";
        queueNotification($db, (string)$row['subscriber_email'], $subject, $body, $now);
    }
    return count($recipients);
}

/**
 * Handles a sign-up from the status page. Returns ['ok' => bool, 'message' => string].
 *
 * The reply is the same whether or not the address was already subscribed, so the form
 * does not reveal who has subscribed. No email goes out for an address that is already
 * subscribed, or that was sent a confirmation within the cooldown.
 */
function requestSubscription(Db $db, string $rawEmail, int $now): array
{
    $email = normalizeEmail($rawEmail);
    if (!isPlausibleEmail($email)) {
        return ['ok' => false, 'message' => 'Enter a valid email address.'];
    }
    $siteUrl = siteBaseUrl($db);
    if ($siteUrl === '') {
        return ['ok' => false, 'message' => 'Email updates are not set up on this site yet.'];
    }

    $generic = ['ok' => true, 'message' => 'Thanks. If that address can receive email, check it for a link to confirm your subscription.'];
    $row = $db->one('SELECT subscriber_id, subscriber_token_issued, subscriber_confirmed, subscriber_unsubscribed FROM subscribers WHERE subscriber_email = ?', [$email]);
    if ($row !== null) {
        if ($row['subscriber_confirmed'] !== null && $row['subscriber_unsubscribed'] === null) {
            return $generic;
        }
        if ((int)$row['subscriber_token_issued'] > $now - SUBSCRIBE_COOLDOWN_SECONDS) {
            return $generic;
        }
    }

    $token = newSubscriberToken();
    try {
        $db->transaction(function (Db $db) use ($row, $email, $token, $siteUrl, $now): void {
            if ($row !== null) {
                $db->execute(
                    'UPDATE subscribers SET subscriber_token = ?, subscriber_token_issued = ?, subscriber_confirmed = NULL, subscriber_unsubscribed = NULL WHERE subscriber_id = ?',
                    [$token, $now, (int)$row['subscriber_id']]
                );
            } else {
                $db->insert('subscribers', [
                    'subscriber_email' => $email,
                    'subscriber_token' => $token,
                    'subscriber_token_issued' => $now,
                    'subscriber_created' => $now,
                ], 'subscriber_id');
            }
            $confirmUrl = $siteUrl . '/subscribe-confirm.php?token=' . $token;
            $body = "Confirm your subscription to status updates by opening this link:\n\n"
                . $confirmUrl . "\n\n"
                . "The link works for seven days. If you did not ask for this, ignore this email.\n";
            queueNotification($db, $email, 'Confirm your subscription to status updates', $body, $now);
        });
    } catch (PDOException $e) {
        // Two requests for the same new address at once. The first one wins.
        error_log('status-page: subscribe race: ' . $e->getMessage());
    }
    return $generic;
}

/** Confirms a subscription from its link. Returns true when the address is now subscribed. */
function confirmSubscription(Db $db, string $token, int $now): bool
{
    if (!isSubscriberToken($token)) {
        return false;
    }
    $row = $db->one('SELECT subscriber_id, subscriber_token_issued, subscriber_confirmed, subscriber_unsubscribed FROM subscribers WHERE subscriber_token = ?', [$token]);
    if ($row === null || $row['subscriber_unsubscribed'] !== null) {
        return false;
    }
    if ($row['subscriber_confirmed'] !== null) {
        return true;
    }
    if ((int)$row['subscriber_token_issued'] < $now - SUBSCRIBE_CONFIRM_WINDOW_SECONDS) {
        return false;
    }
    $db->execute('UPDATE subscribers SET subscriber_confirmed = ? WHERE subscriber_id = ?', [$now, (int)$row['subscriber_id']]);
    return true;
}

/** Ends a subscription from its link. Returns true when a subscription was ended. */
function unsubscribeSubscription(Db $db, string $token, int $now): bool
{
    if (!isSubscriberToken($token)) {
        return false;
    }
    return $db->execute(
        'UPDATE subscribers SET subscriber_unsubscribed = ? WHERE subscriber_token = ? AND subscriber_unsubscribed IS NULL',
        [$now, $token]
    ) > 0;
}

/**
 * Sends a batch of due messages. $send is called with (recipient, subject, body) and
 * must throw on failure. Returns counts of sent, scheduled for retry, and given up on.
 *
 * @param callable(string, string, string): void $send
 * @return array{sent: int, retry: int, failed: int}
 */
function dispatchNotifications(Db $db, callable $send, int $now, int $limit = 50): array
{
    $counts = ['sent' => 0, 'retry' => 0, 'failed' => 0];
    $rows = $db->all(
        "SELECT notification_id, notification_recipient, notification_subject, notification_body, notification_attempts FROM notification_queue
         WHERE notification_status = 'PENDING' AND notification_next_attempt <= ? ORDER BY notification_id LIMIT " . max(1, $limit),
        [$now]
    );
    foreach ($rows as $row) {
        $id = (int)$row['notification_id'];
        try {
            $send((string)$row['notification_recipient'], (string)$row['notification_subject'], (string)$row['notification_body']);
            $db->execute(
                "UPDATE notification_queue SET notification_status = 'SENT', notification_sent = ?, notification_attempts = notification_attempts + 1, notification_last_error = NULL WHERE notification_id = ?",
                [$now, $id]
            );
            $counts['sent']++;
        } catch (Throwable $e) {
            $attempts = (int)$row['notification_attempts'] + 1;
            $error = mb_substr($e->getMessage(), 0, 255);
            if ($attempts >= NOTIFY_MAX_ATTEMPTS) {
                $db->execute(
                    "UPDATE notification_queue SET notification_status = 'FAILED', notification_attempts = ?, notification_last_error = ? WHERE notification_id = ?",
                    [$attempts, $error, $id]
                );
                $counts['failed']++;
            } else {
                $db->execute(
                    'UPDATE notification_queue SET notification_attempts = ?, notification_next_attempt = ?, notification_last_error = ? WHERE notification_id = ?',
                    [$attempts, $now + notificationBackoffSeconds($attempts), $error, $id]
                );
                $counts['retry']++;
            }
        }
    }
    return $counts;
}

/** How many messages are waiting to be sent, and how many have failed for good. */
function notificationCounts(Db $db): array
{
    $rows = $db->all('SELECT notification_status, COUNT(*) AS total FROM notification_queue GROUP BY notification_status');
    $counts = ['PENDING' => 0, 'FAILED' => 0, 'SENT' => 0];
    foreach ($rows as $row) {
        $counts[(string)$row['notification_status']] = (int)$row['total'];
    }
    return $counts;
}
