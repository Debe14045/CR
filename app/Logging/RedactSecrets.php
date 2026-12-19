<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Formatter\FormatterInterface;
use Monolog\LogRecord;

/**
 * Samarkan hash password dan token "ingat saya" di log. Pesan error database memuat nilai
 * yang gagal disimpan, jadi tanpa ini hash ikut tertulis ke storage/logs.
 */
class RedactSecrets
{
    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getLogger()->getHandlers() as $handler) {
            $handler->setFormatter($this->wrap($handler->getFormatter()));
        }
    }

    private function wrap(FormatterInterface $formatter): FormatterInterface
    {
        return new class($formatter) implements FormatterInterface
        {
            public function __construct(private FormatterInterface $inner)
            {
            }

            public function format(LogRecord $record): mixed
            {
                return $this->redact($this->inner->format($record));
            }

            public function formatBatch(array $records): mixed
            {
                return $this->redact($this->inner->formatBatch($records));
            }

            private function redact(mixed $text): mixed
            {
                return is_string($text)
                    ? preg_replace(['~\$2[aby]\$\d\d\$[./A-Za-z0-9]{53}~', '~\b[A-Za-z0-9]{60}\b~'], '[disamarkan]', $text)
                    : $text;
            }
        };
    }
}
