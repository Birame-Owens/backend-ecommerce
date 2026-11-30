<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Evenement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports CSV pour l'analyse hors ligne (recommandation, détection d'anomalies).
 *
 * Les identifiants qui permettent de reconnaître une personne (cookie visiteur,
 * compte client, empreinte d'appareil) sont remplacés par un pseudonyme :
 * un HMAC calculé avec la clé de l'application. Le pseudonyme est stable d'un
 * export à l'autre, mais ne peut pas être inversé sans cette clé, qui ne quitte
 * jamais le serveur. Aucun nom, email, téléphone ni adresse n'est exporté.
 */
class ExportAnalytiqueController extends Controller
{
    private const TAILLE_LOT = 2000;

    public function evenements(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'date_debut' => 'nullable|date',
            'date_fin' => 'nullable|date|after_or_equal:date_debut',
        ]);

        $requete = Evenement::query()
            ->select(['id', 'session_id', 'empreinte', 'appareil', 'client_id', 'type',
                'produit_id', 'categorie_id', 'commande_id', 'terme_recherche', 'metadata', 'created_at'])
            ->when($validated['date_debut'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d . ' 00:00:00'))
            ->when($validated['date_fin'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d . ' 23:59:59.999'));

        $visiteursInternes = $this->visiteursInternes();

        return $this->csv('evenements', [
            'visiteur', 'client', 'interne', 'type', 'produit_id', 'categorie_id', 'a_commande',
            'terme_recherche', 'metadata', 'empreinte', 'appareil', 'horodatage',
        ], function () use ($requete, $visiteursInternes) {
            // lazyById : lots par clé primaire, mémoire constante quel que soit le volume.
            foreach ($requete->lazyById(self::TAILLE_LOT) as $e) {
                yield [
                    $this->pseudonyme('visiteur', $e->session_id),
                    $this->pseudonyme('client', $e->client_id),
                    isset($visiteursInternes[$e->session_id]) ? 1 : 0,
                    $e->type,
                    $e->produit_id,
                    $e->categorie_id,
                    $e->commande_id !== null ? 1 : 0,
                    $e->terme_recherche,
                    $e->metadata ? json_encode($e->metadata, JSON_UNESCAPED_UNICODE) : null,
                    $this->pseudonyme('empreinte', $e->empreinte),
                    $e->appareil,
                    $e->created_at?->utc()->format('Y-m-d\TH:i:s.v\Z'),
                ];
            }
        });
    }

    public function catalogue(): StreamedResponse
    {
        $produits = DB::table('produits')
            ->leftJoin('categories', 'categories.id', '=', 'produits.categorie_id')
            ->select([
                'produits.id', 'produits.nom', 'produits.categorie_id',
                'categories.nom as categorie_nom', 'categories.parent_id as categorie_parent_id',
                'produits.prix', 'produits.prix_promo', 'produits.est_visible', 'produits.created_at',
            ])
            ->orderBy('produits.id');

        return $this->csv('catalogue', [
            'produit_id', 'nom', 'categorie_id', 'categorie_nom', 'categorie_parent_id',
            'prix', 'prix_promo', 'est_visible', 'cree_le',
        ], function () use ($produits) {
            foreach ($produits->cursor() as $p) {
                yield [
                    $p->id, $p->nom, $p->categorie_id, $p->categorie_nom, $p->categorie_parent_id,
                    $p->prix, $p->prix_promo, $p->est_visible ? 1 : 0, $p->created_at,
                ];
            }
        });
    }

    /**
     * Visiteurs (cookie) qui se sont connectés au moins une fois avec un compte
     * interne (tests, administration). Ils sont marqués, pas retirés : l'analyse
     * choisit de les exclure ou non.
     *
     * @return array<string, true>
     */
    private function visiteursInternes(): array
    {
        $clients = config('services.export_analytique.clients_internes', []);
        if (empty($clients)) {
            return [];
        }

        return Evenement::query()
            ->whereIn('client_id', $clients)
            ->distinct()
            ->pluck('session_id')
            ->mapWithKeys(fn ($s) => [$s => true])
            ->all();
    }

    private function pseudonyme(string $espace, mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        // Un espace par type d'identifiant : un même nombre ne donne pas le même
        // pseudonyme comme client et comme visiteur. 16 caractères hexadécimaux
        // (64 bits) suffisent à éviter les collisions à cette échelle.
        return substr(hash_hmac('sha256', $espace . ':' . $valeur, (string) config('app.key')), 0, 16);
    }

    /**
     * @param  callable(): iterable<array<int, mixed>>  $lignes
     */
    private function csv(string $nom, array $entete, callable $lignes): StreamedResponse
    {
        $fichier = sprintf('%s_%s.csv', $nom, now()->format('Y-m-d'));

        return response()->streamDownload(function () use ($entete, $lignes) {
            $sortie = fopen('php://output', 'w');
            fputcsv($sortie, $entete);
            foreach ($lignes() as $ligne) {
                fputcsv($sortie, $ligne);
            }
            fclose($sortie);
        }, $fichier, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
