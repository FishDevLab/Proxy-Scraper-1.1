<?php

declare(strict_types=1);

class OpzioniCLI
{
    public static function analizza(): array
    {
        return getopt('', [
            'sorgente::',
            'file::',
            'limite::',
            'timeout::',
            'thread::',
            'dump::',
            'formato::'
        ]);
    }
}

class RichiestaHTTP
{
    public static function esegui(string $url, int $timeout = 10): string
    {
        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'ValidatoreProxy/1.0'
        ]);

        $contenuto = curl_exec($ch);
        curl_close($ch);

        return $contenuto ?: '';
    }
}

class Proxy
{
    public string $ip;
    public int $porta;
    public float $latenza = 0;
    public bool $valido = false;

    public function __construct(string $ip, int $porta)
    {
        $this->ip = $ip;
        $this->porta = $porta;
    }

    public function indirizzo(): string
    {
        return "{$this->ip}:{$this->porta}";
    }
}

class CaricatoreProxy
{
    public static function daFile(string $file): array
    {
        if (!file_exists($file)) {
            throw new RuntimeException("File non trovato.");
        }

        $righe = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return self::analizzaRighe($righe);
    }

    public static function daURL(string $url): array
    {
        $contenuto = RichiestaHTTP::esegui($url);
        $righe = explode("\n", $contenuto);
        return self::analizzaRighe($righe);
    }

    private static function analizzaRighe(array $righe): array
    {
        $proxies = [];

        foreach ($righe as $riga) {
            if (preg_match('/(\d+\.\d+\.\d+\.\d+):(\d+)/', trim($riga), $match)) {
                $proxies[] = new Proxy($match[1], (int)$match[2]);
            }
        }

        return $proxies;
    }
}

class ValidatoreProxy
{
    private int $timeout;
    private int $thread;
    private string $urlTest = "https://httpbin.org/ip";

    public function __construct(int $timeout = 5, int $thread = 50)
    {
        $this->timeout = $timeout;
        $this->thread = $thread;
    }

    public function valida(array $proxies, ?int $limite = null): array
    {
        if ($limite !== null) {
            $proxies = array_slice($proxies, 0, $limite);
        }

        $multi = curl_multi_init();
        $gestori = [];
        $risultati = [];

        foreach ($proxies as $proxy) {

            $ch = curl_init($this->urlTest);

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_PROXY => $proxy->indirizzo(),
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->timeout,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_FOLLOWLOCATION => false
            ]);

            curl_multi_add_handle($multi, $ch);

            $gestori[(int)$ch] = [
                'gestore' => $ch,
                'proxy' => $proxy,
                'inizio' => microtime(true)
            ];
        }

        do {
            $stato = curl_multi_exec($multi, $attivi);
            curl_multi_select($multi);
        } while ($attivi && $stato === CURLM_OK);

        foreach ($gestori as $info) {

            $proxy = $info['proxy'];
            $ch = $info['gestore'];

            $errore = curl_error($ch);
            $codiceHTTP = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            $proxy->latenza = round((microtime(true) - $info['inizio']) * 1000, 2);

            if (!$errore && $codiceHTTP === 200) {
                $proxy->valido = true;
            }

            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);

            $risultati[] = $proxy;
        }

        curl_multi_close($multi);

        return $risultati;
    }
}

class EsportatoreProxy
{
    public static function esporta(array $proxies, string $formato = 'txt', string $dump = 'validi'): void
    {
        if ($dump === 'validi') {
            $proxies = array_filter($proxies, fn($p) => $p->valido);
        }

        if ($formato === 'json') {
            file_put_contents('output.json', json_encode($proxies, JSON_PRETTY_PRINT));
        } else {
            $righe = [];
            foreach ($proxies as $proxy) {
                $stato = $proxy->valido ? 'VALIDO' : 'FALLITO';
                $righe[] = "{$proxy->indirizzo()} | {$stato} | {$proxy->latenza}ms";
            }
            file_put_contents('output.txt', implode(PHP_EOL, $righe));
        }
    }
}

class StrumentoProxy
{
    public function esegui(): void
    {
        $opzioni = OpzioniCLI::analizza();

        $timeout = (int)($opzioni['timeout'] ?? 5);
        $thread  = (int)($opzioni['thread'] ?? 50);
        $limite  = isset($opzioni['limite']) ? (int)$opzioni['limite'] : null;
        $dump    = $opzioni['dump'] ?? 'validi';
        $formato = $opzioni['formato'] ?? 'txt';

        if (!empty($opzioni['file'])) {
            $proxies = CaricatoreProxy::daFile($opzioni['file']);
        } elseif (!empty($opzioni['sorgente'])) {
            $proxies = CaricatoreProxy::daURL($opzioni['sorgente']);
        } else {
            throw new RuntimeException("Specifica --file= oppure --sorgente=");
        }

        echo "Proxy caricati: " . count($proxies) . PHP_EOL;

        $validatore = new ValidatoreProxy($timeout, $thread);
        $risultati = $validatore->valida($proxies, $limite);

        $validi = count(array_filter($risultati, fn($p) => $p->valido));
        echo "Proxy validi: {$validi}" . PHP_EOL;

        EsportatoreProxy::esporta($risultati, $formato, $dump);

        echo "Operazione completata." . PHP_EOL;
    }
}

$strumento = new StrumentoProxy();
$strumento->esegui();
