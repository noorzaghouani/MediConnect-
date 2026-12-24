<?php

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;

final readonly class VraiNavigateur
{
    private const array PROGRAMMES = [
        '/usr/bin/google-chrome',
        '/usr/bin/chromium',
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        'C:/Program Files/Google/Chrome/Application/chrome.exe',
    ];

    private const string AVANT = <<<'JS'
        const erreurs = [];
        addEventListener('error', ({ message }) => erreurs.push(message));
        addEventListener('unhandledrejection', ({ reason }) => erreurs.push(String(reason)));
        for (const dialogue of ['alert', 'confirm', 'prompt']) {
            window[dialogue] = (texte) => { erreurs.push(`${dialogue}(${texte})`); };
        }
        const patienter = (duree) => new Promise((suite) => setTimeout(suite, duree));
        window.fetch = (adresse, { signal }) => new Promise((repondre, refuser) => {
            const { pathname, search } = new URL(adresse, document.baseURI);
            const reponse = REPONSES[pathname + search];
            signal.addEventListener('abort', () => refuser(signal.reason));
            setTimeout(() => repondre({
                ok: Boolean(reponse),
                status: reponse ? 200 : 500,
                json: async () => JSON.parse(reponse.contenu),
            }), reponse?.delai ?? 0);
        });
        JS;

    private const string APRES = <<<'JS'
        let observations = null;
        try {
            observations = await (async () => { SCENARIO })();
        } catch (erreur) {
            erreurs.push(String(erreur));
        }
        const sortie = document.createElement('output');
        sortie.id = 'observations';
        sortie.textContent = JSON.stringify({ erreurs, observations });
        document.body.append(sortie);
        JS;

    private function __construct(private string $programme)
    {
    }

    public static function trouver(): ?self
    {
        $programme = array_find(self::PROGRAMMES, static fn (string $chemin): bool => is_file($chemin));

        return null === $programme ? null : new self($programme);
    }

    public function jouer(string $page, string $scenario, array $reponses = []): mixed
    {
        $racine = strtr(\dirname(__DIR__, 2), ['\\' => '/', '%' => '%25', ' ' => '%20', '#' => '%23']);
        $fichiers = 'file:///'.ltrim($racine, '/').'/public/';
        $avant = str_replace('REPONSES', json_encode($reponses, \JSON_FORCE_OBJECT | \JSON_HEX_TAG | \JSON_THROW_ON_ERROR), self::AVANT);
        $apres = str_replace('SCENARIO', $scenario, self::APRES);

        $page = preg_replace('~((?:src|href)=")/(?=(?:css|js|vendor|images)/)~', '$1'.$fichiers, $page);
        $dom = $this->ouvrir(strtr((string) $page, [
            '<head>' => "<head><base href=\"http://localhost/\"><script>$avant</script>",
            '</body>' => "<script type=\"module\">$apres</script></body>",
        ]));

        $sortie = \Dom\HTMLDocument::createFromString($dom, \LIBXML_NOERROR)->getElementById('observations');
        Assert::assertNotNull($sortie, 'Le navigateur n’a pas terminé le scénario.');
        $resultat = (array) json_decode((string) $sortie->textContent, true, flags: \JSON_THROW_ON_ERROR);
        Assert::assertSame([], $resultat['erreurs'], 'Erreurs JavaScript.');

        return $resultat['observations'];
    }

    private function ouvrir(string $page): string
    {
        $dossier = \dirname(__DIR__, 2).'/var/cache/navigateur';
        if (!is_dir($dossier)) {
            mkdir($dossier, recursive: true);
        }
        file_put_contents("$dossier/page.html", $page);

        $processus = proc_open([
            $this->programme,
            '--headless=new',
            '--disable-gpu',
            '--no-first-run',
            '--host-resolver-rules=MAP * ~NOTFOUND',
            '--allow-file-access-from-files',
            "--user-data-dir=$dossier/profil",
            '--virtual-time-budget=10000',
            '--dump-dom',
            "$dossier/page.html",
        ], [1 => ['pipe', 'w'], 2 => ['file', "$dossier/erreurs.log", 'w']], $tubes);
        Assert::assertIsResource($processus, "Impossible de lancer $this->programme.");
        $dom = (string) stream_get_contents($tubes[1]);
        proc_close($processus);

        return $dom;
    }
}
