<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Evenement;
use App\Models\Produit;
use App\Models\RecommandationProduit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Consultation (lecture seule) des produits similaires calculés chaque nuit
 * par le module d'analyse (table recommandations_produits), et taux de clic
 * des listes affichées selon leur origine (modèle ou règle de repli).
 */
class RecommandationController extends Controller
{
    private const JOURS_CLICS = 30;

    public function index(): JsonResponse
    {
        $version = config('recommandations.version');
        $fraicheur = (int) config('recommandations.fraicheur_heures');

        $lignes = RecommandationProduit::where('version', $version)
            ->orderBy('produit_id')->orderBy('rang')
            ->get(['produit_id', 'voisin_id', 'rang', 'score', 'calcule_le']);

        $calculeLe = $lignes->max('calcule_le');
        $produits = Produit::withTrashed()
            ->with(['category:id,nom', 'images_produits'])
            ->whereIn('id', $lignes->pluck('produit_id')->merge($lignes->pluck('voisin_id'))->unique())
            ->get()
            ->keyBy('id');

        $resume = fn (?Produit $p) => $p ? [
            'id' => $p->id,
            'nom' => $p->nom,
            'slug' => $p->slug,
            'image' => $p->image,
            'categorie_id' => $p->categorie_id,
            'categorie' => $p->category?->nom,
            'est_visible' => (bool) $p->est_visible && ! $p->trashed(),
        ] : null;

        $liste = $lignes->groupBy('produit_id')->map(function ($voisins, $produitId) use ($produits, $resume) {
            $produit = $produits->get($produitId);

            return [
                'produit' => $resume($produit),
                'voisins' => $voisins->map(function ($v) use ($produits, $produit, $resume) {
                    $voisin = $produits->get($v->voisin_id);

                    return [
                        'rang' => $v->rang,
                        'score' => round($v->score, 4),
                        'meme_categorie' => $produit && $voisin && $produit->categorie_id === $voisin->categorie_id,
                        'produit' => $resume($voisin),
                    ];
                })->filter(fn ($v) => $v['produit'] !== null)->values(),
            ];
        })->filter(fn ($l) => $l['produit'] !== null)
            ->sortBy(fn ($l) => mb_strtolower($l['produit']['nom']))
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'version' => $version,
                'calcule_le' => $calculeLe?->toIso8601String(),
                'fraicheur_heures' => $fraicheur,
                'est_perime' => ! $calculeLe || $calculeLe->lt(now()->subHours($fraicheur)),
                'nb_produits' => $liste->count(),
                'nb_voisins' => $lignes->count(),
                'jours_clics' => self::JOURS_CLICS,
                'clics' => $this->tauxDeClic(),
                'produits' => $liste,
            ],
        ]);
    }

    /**
     * Affichages et clics des produits similaires sur 30 jours, par origine
     * de la liste (version du modèle ou règle de repli) : la comparaison en
     * conditions réelles du modèle et de l'ancienne règle.
     */
    private function tauxDeClic(): array
    {
        $comptes = Evenement::query()
            ->whereIn('type', ['reco_affichee', 'clic_reco'])
            ->where('created_at', '>=', now()->subDays(self::JOURS_CLICS))
            ->whereRaw("metadata->>'source' = 'produits_similaires'")
            ->groupBy('type', DB::raw("metadata->>'version'"))
            ->select('type', DB::raw("metadata->>'version' as version"), DB::raw('count(*) as total'))
            ->get();

        return $comptes->groupBy('version')->map(function ($lignes, $version) {
            $affichages = (int) $lignes->firstWhere('type', 'reco_affichee')?->total;
            $clics = (int) $lignes->firstWhere('type', 'clic_reco')?->total;

            return [
                'version' => $version ?: 'inconnue',
                'affichages' => $affichages,
                'clics' => $clics,
                'taux' => $affichages > 0 ? round($clics / $affichages * 100, 1) : null,
            ];
        })->sortBy('version')->values()->all();
    }
}
