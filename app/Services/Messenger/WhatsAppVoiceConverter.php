<?php

namespace App\Services\Messenger;

class WhatsAppVoiceConverter
{
    /**
     * @return array{0: string, 1: string, 2: string, 3: bool}
     */
    public function prepare(string $filePath, string $originalName, ?string $mimeType): array
    {
        if (! is_file($filePath)) {
            throw new \RuntimeException(__('Не удалось прочитать аудиофайл.'));
        }

        if ($this->canTranscodeWithFfmpeg()) {
            return $this->transcode($filePath);
        }

        if ($this->isOggOpusFile($filePath)) {
            return [$filePath, 'voice.ogg', 'audio/ogg', false];
        }

        throw new \RuntimeException(
            __('Для голосовых WhatsApp нужен ffmpeg на сервере (конвертация в OGG/Opus).'),
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: bool}
     */
    protected function transcode(string $filePath): array
    {
        $outputPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('erfox_voice_', true).'.ogg';

        $command = sprintf(
            'ffmpeg -y -i %s -vn -map_metadata -1 -c:a libopus -application voip -b:a 32k -vbr on -compression_level 10 -ac 1 -ar 48000 %s 2>&1',
            escapeshellarg($filePath),
            escapeshellarg($outputPath),
        );

        if ($this->runShellCommand($command) === 0 && is_file($outputPath) && filesize($outputPath) >= 256 && $this->isOggOpusFile($outputPath)) {
            return [$outputPath, 'voice.ogg', 'audio/ogg', true];
        }

        if (is_file($outputPath)) {
            @unlink($outputPath);
        }

        throw new \RuntimeException(__('Не удалось конвертировать аудио для WhatsApp. Установите ffmpeg с libopus.'));
    }

    protected function isOggOpusFile(string $filePath): bool
    {
        $handle = @fopen($filePath, 'rb');

        if (! is_resource($handle)) {
            return false;
        }

        $header = (string) fread($handle, 64);
        fclose($handle);

        return str_starts_with($header, 'OggS') && str_contains($header, 'OpusHead');
    }

    protected function canTranscodeWithFfmpeg(): bool
    {
        if (! function_exists('exec') && ! function_exists('proc_open')) {
            return false;
        }

        return $this->runShellCommand('ffmpeg -version 2>&1') === 0;
    }

    protected function runShellCommand(string $command): int
    {
        if (function_exists('exec')) {
            $output = [];
            $code = 1;
            @exec($command, $output, $code);

            return (int) $code;
        }

        if (! function_exists('proc_open')) {
            return 1;
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes);

        if (! is_resource($process)) {
            return 1;
        }

        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return (int) proc_close($process);
    }
}
