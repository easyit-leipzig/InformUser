<?php
function getEmailSignature(): string
{
    $path = __DIR__ . '/../inc/email_signature.inc';
    return is_readable($path) ? (string) file_get_contents($path) : '';
}

function getGermanDateFromMysql($value, $withTime = false): string
{
    $timestamp = strtotime((string) $value);
    if ($timestamp === false) {
        return (string) $value;
    }
    return date($withTime ? 'd.m.Y H:i' : 'd.m.Y', $timestamp);
}

function delteOrphansFromMessage(PDO $pdo): void
{
    $pdo->exec('DELETE m FROM message m LEFT JOIN message_user mu ON mu.from_message = m.id WHERE mu.id IS NULL');
}
