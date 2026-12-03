<?php

namespace Nawasara\Notification\Tests;

use Nawasara\Notification\Channels\TelegramChannel;
use PHPUnit\Framework\TestCase;

/**
 * Token bot tidak boleh keluar lewat galat.
 *
 * Ditulis setelah log prod memuat token utuh: galat koneksi Laravel menyebut
 * URL Bot API lengkap (`.../bot<token>/sendMessage`), dan galat itu tercatat
 * di log Laravel serta di kolom `error` NotificationLog.
 */
class TelegramTokenRedactionTest extends TestCase
{
    private const TOKEN = '1234567890:AAEabcdefghijklmnopqrstuvwxyz012345';

    public function test_galat_koneksi_tidak_memuat_token(): void
    {
        try {
            TelegramChannel::guarded(self::TOKEN, function () {
                $inner = new \RuntimeException('cURL error 35 for https://api.telegram.org/bot'.self::TOKEN.'/sendMessage');
                throw new \RuntimeException('cURL error 35: Recv failure for https://api.telegram.org/bot'.self::TOKEN.'/sendMessage', 0, $inner);
            });
            $this->fail('galat seharusnya dilempar ulang');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString(self::TOKEN, $e->getMessage());
            $this->assertStringContainsString('bot<token>/sendMessage', $e->getMessage());
            // Rantai galat ikut dicatat Laravel; galat aslinya memuat URL.
            $this->assertNull($e->getPrevious());
        }
    }

    public function test_jejak_galat_tidak_memuat_token(): void
    {
        try {
            TelegramChannel::guarded(self::TOKEN, fn () => throw new \RuntimeException('putus'));
        } catch (\RuntimeException $e) {
            // Argumen fungsi ikut tercatat di jejak bila zend.exception_ignore_args=Off.
            $this->assertStringNotContainsString(self::TOKEN, serialize(array_map(
                fn ($f) => array_map(fn ($a) => is_object($a) ? get_class($a) : $a, $f['args'] ?? []),
                $e->getTrace(),
            )));

            return;
        }
        $this->fail('galat seharusnya dilempar ulang');
    }

    public function test_hasil_sukses_diteruskan_apa_adanya(): void
    {
        $this->assertSame('ok', TelegramChannel::guarded(self::TOKEN, fn () => 'ok'));
    }

    public function test_token_lain_berbentuk_token_bot_ikut_disapu(): void
    {
        $text = 'gagal di https://api.telegram.org/bot987654321:ZZZabcdefghijklmnopqrstuvwxyz/getMe';

        $this->assertSame(
            'gagal di https://api.telegram.org/bot<token>/getMe',
            TelegramChannel::redact($text, self::TOKEN),
        );
    }
}
