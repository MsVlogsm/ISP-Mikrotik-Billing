<?php

namespace Tests\Unit;

use App\Services\RouterOsApiLogStream;
use PHPUnit\Framework\TestCase;
use RouterOS\Query;

class RouterOsApiLogStreamTest extends TestCase
{
    public function test_it_extracts_a_log_sentence_from_a_complete_api_frame(): void
    {
        $stream = new RouterOsApiLogStream;
        $sentence = $this->sentence([
            '!re',
            '=.id=*A',
            '=time=dec/18 20:00:00',
            '=topics=ppp,info',
            '=message=user logged out',
        ]);

        $socket = $this->socketPair();
        fwrite($socket[0], $sentence);

        $sentences = $stream->readSentences($socket[1], 1);

        $this->assertCount(1, $sentences);
        $this->assertSame([
            '.id' => '*A',
            'time' => 'dec/18 20:00:00',
            'topics' => 'ppp,info',
            'message' => 'user logged out',
        ], $stream->parseLogEntry($sentences[0]));

        fclose($socket[0]);
        fclose($socket[1]);
    }

    public function test_it_keeps_partial_api_words_until_the_remaining_bytes_arrive(): void
    {
        $stream = new RouterOsApiLogStream;
        $frame = $this->sentence(['!re', '=message=link down']);
        $socket = $this->socketPair();

        fwrite($socket[0], substr($frame, 0, 3));
        $this->assertSame([], $stream->readSentences($socket[1], 1));

        fwrite($socket[0], substr($frame, 3));
        $sentences = $stream->readSentences($socket[1], 1);

        $this->assertCount(1, $sentences);
        $this->assertSame(['message' => 'link down'], $stream->parseLogEntry($sentences[0]));

        fclose($socket[0]);
        fclose($socket[1]);
    }

    public function test_it_decodes_a_log_message_with_a_multi_byte_word_length(): void
    {
        $stream = new RouterOsApiLogStream;
        $message = str_repeat('x', 200);
        $socket = $this->socketPair();
        fwrite($socket[0], $this->sentence(['!re', '=message='.$message]));

        $sentences = $stream->readSentences($socket[1], 1);

        $this->assertSame(['message' => $message], $stream->parseLogEntry($sentences[0]));

        fclose($socket[0]);
        fclose($socket[1]);
    }

    public function test_it_treats_an_interrupted_select_as_a_clean_shutdown_when_stop_is_requested(): void
    {
        if (! function_exists('pcntl_async_signals') || ! function_exists('pcntl_alarm')) {
            $this->markTestSkipped('PCNTL signal handling is not available.');
        }

        $stream = new RouterOsApiLogStream;
        $socket = $this->socketPair();
        $previousAsyncSignals = pcntl_async_signals();
        $previousHandler = pcntl_signal_get_handler(SIGALRM);
        $shouldStop = false;

        try {
            pcntl_async_signals(true);
            pcntl_signal(SIGALRM, function () use (&$shouldStop): void {
                $shouldStop = true;
            });
            pcntl_alarm(1);

            $this->assertSame([], $stream->readSentences($socket[1], 5, function () use (&$shouldStop): bool {
                return $shouldStop;
            }));
            $this->assertTrue($shouldStop);
        } finally {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, $previousHandler);
            pcntl_async_signals($previousAsyncSignals);
            fclose($socket[0]);
            fclose($socket[1]);
        }
    }

    public function test_it_builds_tagged_listener_and_cancel_api_sentences(): void
    {
        $listener = (new Query('/log/listen'))->tag('xlink-test');
        $cancel = new Query('/cancel', ['=tag=xlink-test']);

        $this->assertSame(['/log/listen', '.tag=xlink-test'], $listener->getQuery());
        $this->assertSame(['/cancel', '=tag=xlink-test'], $cancel->getQuery());
    }

    public function test_it_ignores_non_event_api_sentences(): void
    {
        $stream = new RouterOsApiLogStream;

        $this->assertNull($stream->parseLogEntry(['!empty']));
    }

    public function test_it_reconnects_when_the_router_finishes_the_listener_command(): void
    {
        $stream = new RouterOsApiLogStream;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ended unexpectedly');

        $stream->parseLogEntry(['!done']);
    }

    public function test_it_surfaces_routeros_listener_traps(): void
    {
        $stream = new RouterOsApiLogStream;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('listener rejected');

        $stream->parseLogEntry(['!trap', '=message=listener rejected']);
    }

    private function sentence(array $words): string
    {
        $encoded = '';
        foreach ([...$words, ''] as $word) {
            $length = strlen($word);
            if ($length <= 0x7F) {
                $prefix = chr($length);
            } elseif ($length <= 0x3FFF) {
                $prefix = pack('n', 0x8000 + $length);
            } elseif ($length <= 0x1FFFFF) {
                $prefix = substr(pack('N', 0xC00000 + $length), 1);
            } else {
                throw new \RuntimeException('Test word is too long.');
            }

            $encoded .= $prefix.$word;
        }

        return $encoded;
    }

    private function socketPair(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertIsArray($pair);

        return $pair;
    }
}

[executed on device: aix.xlinkbd.net (a87a5a4d-4660-4979-a6af-48f7cb1908ba)]