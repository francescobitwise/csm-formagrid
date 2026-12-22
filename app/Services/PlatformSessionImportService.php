<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Carbon;

final class PlatformSessionImportService
{
    /**
     * @return array{rows: list<array{started_at: Carbon, ended_at: Carbon, total_seconds: int, ip_address: ?string, user_agent: ?string}>, errors: list<string>}
     */
    public function parse(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return ['rows' => [], 'errors' => ['Impossibile leggere il file.']];
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);

            return ['rows' => [], 'errors' => ['CSV vuoto.']];
        }

        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        rewind($handle);

        $header = fgetcsv($handle, 0, $delimiter);
        if (! is_array($header)) {
            fclose($handle);

            return ['rows' => [], 'errors' => ['CSV vuoto.']];
        }

        if (isset($header[0])) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]) ?? (string) $header[0];
        }

        $map = $this->normalizeHeader($header);
        $missing = array_values(array_filter(['ingresso', 'uscita'], fn (string $key) => ! isset($map[$key])));
        if ($missing !== []) {
            fclose($handle);

            return [
                'rows' => [],
                'errors' => ['Colonne obbligatorie mancanti: '.implode(', ', $missing).'. Usa la virgola o il punto e virgola come separatore.'],
            ];
        }

        if (! isset($map['minuti_permanenza']) && ! isset($map['permanenza'])) {
            fclose($handle);

            return [
                'rows' => [],
                'errors' => ['Aggiungi la colonna minuti_permanenza oppure permanenza.'],
            ];
        }

        $rows = [];
        $errors = [];
        $line = 1;
        $processed = 0;
        $maxRows = 2000;

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $processed++;
            if ($processed > $maxRows) {
                $errors[] = "Import interrotto: superato il limite di {$maxRows} righe.";
                break;
            }

            $parsed = $this->parseRow($row, $map, $line);
            if (isset($parsed['error'])) {
                $errors[] = $parsed['error'];
                if (count($errors) >= 50) {
                    $errors[] = 'Altri errori omessi.';
                    break;
                }

                continue;
            }

            $rows[] = $parsed['row'];
        }

        fclose($handle);

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * @param  list<string|null>  $header
     * @return array<string, int>
     */
    private function normalizeHeader(array $header): array
    {
        $map = [];
        foreach ($header as $i => $col) {
            $key = $this->canonical((string) $col);
            if ($key !== '' && ! isset($map[$key])) {
                $map[$key] = $i;
            }
        }

        return $map;
    }

    private function canonical(string $header): string
    {
        $key = strtolower(trim($header));
        $key = str_replace([' ', '-'], '_', $key);

        return match ($key) {
            'ingresso', 'inizio', 'started_at', 'start', 'dal', 'from' => 'ingresso',
            'uscita', 'fine', 'ended_at', 'end', 'al', 'to' => 'uscita',
            'minuti_permanenza', 'permanenza_minuti', 'minuti', 'minutes' => 'minuti_permanenza',
            'secondi_permanenza', 'permanenza_secondi', 'secondi', 'seconds' => 'secondi_permanenza',
            'permanenza', 'durata', 'tempo' => 'permanenza',
            'ip', 'ip_address', 'indirizzo_ip' => 'ip',
            'user_agent', 'useragent', 'browser' => 'user_agent',
            default => $key,
        };
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $map
     * @return array{row: array{started_at: Carbon, ended_at: Carbon, total_seconds: int, ip_address: ?string, user_agent: ?string}}|array{error: string}
     */
    private function parseRow(array $row, array $map, int $line): array
    {
        $started = $this->parseWhen($this->cell($row, $map['ingresso'] ?? null));
        $ended = $this->parseWhen($this->cell($row, $map['uscita'] ?? null));
        if (! $started || ! $ended) {
            return ['error' => "Riga {$line}: ingresso o uscita non sono date valide. Formato atteso: gg/mm/aaaa hh:mm."];
        }

        if ($ended->lessThan($started)) {
            return ['error' => "Riga {$line}: l'uscita è precedente all'ingresso."];
        }

        $seconds = $this->permanenceSeconds($row, $map);
        if ($seconds === null) {
            return ['error' => "Riga {$line}: la permanenza deve essere in minuti, con secondi facoltativi tra 0 e 59."];
        }

        $ip = $this->cell($row, $map['ip'] ?? null);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return ['error' => "Riga {$line}: l'indirizzo IP non è valido."];
        }

        $userAgent = $this->cell($row, $map['user_agent'] ?? null);
        if (mb_strlen($userAgent) > 2000) {
            return ['error' => "Riga {$line}: lo user agent supera i 2000 caratteri."];
        }

        return ['row' => [
            'started_at' => $started,
            'ended_at' => $ended,
            'total_seconds' => $seconds,
            'ip_address' => $ip === '' ? null : $ip,
            'user_agent' => $userAgent === '' ? null : $userAgent,
        ]];
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $map
     */
    private function permanenceSeconds(array $row, array $map): ?int
    {
        if (isset($map['minuti_permanenza'])) {
            $minutes = $this->minutesToSeconds($this->cell($row, $map['minuti_permanenza']));
            if ($minutes === null) {
                return null;
            }

            $extra = 0;
            if (isset($map['secondi_permanenza'])) {
                $rawSeconds = $this->cell($row, $map['secondi_permanenza']);
                if ($rawSeconds !== '') {
                    if (! ctype_digit($rawSeconds) || (int) $rawSeconds > 59) {
                        return null;
                    }
                    $extra = (int) $rawSeconds;
                }
            }

            return $minutes + $extra;
        }

        return $this->minutesToSeconds($this->cell($row, $map['permanenza'] ?? null));
    }

    private function parseWhen(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        foreach ([
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'Y-m-d\TH:i:s',
            'Y-m-d\TH:i',
            'd/m/Y H:i:s',
            'd/m/Y H:i',
            'd/m/Y H.i.s',
            'd/m/Y H.i',
            'd/m/Y',
            'd-m-Y H:i:s',
            'd-m-Y H:i',
            'd-m-Y',
        ] as $format) {
            $dt = \DateTimeImmutable::createFromFormat('!'.$format, $value, new \DateTimeZone('Europe/Rome'));
            $errors = \DateTimeImmutable::getLastErrors();
            $clean = $errors === false
                || ((($errors['warning_count'] ?? 0) === 0) && (($errors['error_count'] ?? 0) === 0));

            if ($dt instanceof \DateTimeImmutable && $clean) {
                return Carbon::instance($dt);
            }
        }

        return null;
    }

    private function minutesToSeconds(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 0;
        }

        $raw = str_replace(' ', '', $raw);
        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } else {
            $raw = str_replace(',', '.', $raw);
        }

        if (! is_numeric($raw)) {
            return null;
        }

        $minutes = (float) $raw;
        if ($minutes < 0 || $minutes > 1_000_000) {
            return null;
        }

        return (int) round($minutes * 60);
    }

    /**
     * @param  list<string|null>  $row
     */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string|null>  $row
     */
    private function cell(array $row, ?int $index): string
    {
        if ($index === null || ! array_key_exists($index, $row)) {
            return '';
        }

        return trim((string) $row[$index]);
    }
}
