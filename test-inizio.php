<?php

/* Coded by FishXLab 2020 */
/* Php 7.4*/
/* Usage: php controllo_proxy.php --url=https://sito.it/proxy.txt /*


class Proxy
{
    public string $ip;
    public int $porta;
    public bool $valido = false;
    public float $latenza = 0;

    public function __construct(string $ip, int $porta)
    {
        $this->ip = $ip;
        $this->porta = $porta;
    }

    public function getIndirizzo(): string
    {
        return $this->ip . ':' . $this->porta;
    }
}

class LettoreProxy
{
    public function daFile(string $percorso): array
    {
        if (!file_exists($percorso)) {
            die("File non trovato.\n");
        }

        $righe = file($percorso, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return $this->creaOggetti($righe);
    }

    public function daUrl(string $url): array
    {
        $contenuto = file_get_contents($url);
        $righe = explode("\n", $contenuto);
        return $this->creaOggetti($righe);
    }

    private function creaOggetti(array $righe): array
    {
        $lista = [];

        foreach ($righe as $riga) {
            if (preg_match('/(\d+\.\d+\.\d+\.\d+):(\d+)/', trim($riga), $match)) {
                $lista[] = new Proxy($match[1], (int)$match[2]);
            }
        }

        return $lista;
    }
}

class VerificatoreProxy
{
    private int $timeout;
    private string $urlTest = "https://httpbin.org/ip";

    public function __construct(int $timeout = 5)
    {
        $this->timeout = $timeout;
    }

    public function verifica(array $listaProxy, ?int $limite = null): array
    {
        if ($limite !== null) {
            $listaProxy = array_slice($listaProxy, 0, $limite);
        }

        foreach ($listaProxy as $proxy) {

            $inizio = microtime(true);

            $ch = curl_init($this->urlTest);

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_PROXY => $proxy->getIndirizzo(),
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->timeout,
                CURLOPT_SSL_VERIFYPEER => false
            ]);

            $risultato = curl_exec($ch);
            $errore = curl_error($ch);
            $codice = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            curl_close($ch);

            $proxy->latenza = round((microtime(true) - $inizio) * 1000, 2);

            if (!$errore && $codice === 200 && $risultato) {
                $proxy->valido = true;
            }

            echo $proxy->getIndirizzo() . " → ";
            echo $proxy->valido ? "VALIDO" : "NON valido";
            echo " ({$proxy->latenza} ms)\n";
        }

        return $listaProxy;
    }
}

class GestoreOutput
{
    public function salva(array $listaProxy, string $nomeFile = "risultato.txt", bool $soloValidi = true): void
    {
        $righe = [];

        foreach ($listaProxy as $proxy) {

            if ($soloValidi && !$proxy->valido) {
                continue;
            }

            $stato = $proxy->valido ? "VALIDO" : "NON_VALIDO";
            $righe[] = $proxy->getIndirizzo() . " | " . $stato . " | " . $proxy->latenza . " ms";
        }

        file_put_contents($nomeFile, implode(PHP_EOL, $righe));
    }
}

class Applicazione
{
    public function avvia(): void
    {
        $opzioni = getopt('', [
            'file::',
            'url::',
            'timeout::',
            'limite::',
            'tutti'
        ]);

        $timeout = isset($opzioni['timeout']) ? (int)$opzioni['timeout'] : 5;
        $limite  = isset($opzioni['limite']) ? (int)$opzioni['limite'] : null;
        $soloValidi = !isset($opzioni['tutti']);

        $lettore = new LettoreProxy();

        if (!empty($opzioni['file'])) {
            $lista = $lettore->daFile($opzioni['file']);
        } elseif (!empty($opzioni['url'])) {
            $lista = $lettore->daUrl($opzioni['url']);
        } else {
            die("Usa --file= oppure --url=\n");
        }

        echo "Proxy caricati: " . count($lista) . "\n\n";

        $verificatore = new VerificatoreProxy($timeout);
        $risultati = $verificatore->verifica($lista, $limite);

        $validi = count(array_filter($risultati, fn($p) => $p->valido));
        echo "\nTotale validi: $validi\n";

        $output = new GestoreOutput();
        $output->salva($risultati, "risultato.txt", $soloValidi);

        echo "Risultato salvato in risultato.txt\n";
    }
}

$app = new Applicazione();
$app->avvia();
