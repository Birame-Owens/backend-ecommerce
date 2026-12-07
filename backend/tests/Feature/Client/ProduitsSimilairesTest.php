<?php

namespace Tests\Feature\Client;

use App\Models\Category;
use App\Models\Produit;
use App\Models\RecommandationProduit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Produits similaires de la fiche produit : voisins calculés par le module
 * d'analyse (table recommandations_produits), complétés par la règle de
 * repli « même catégorie, triés par ventes ».
 */
class ProduitsSimilairesTest extends TestCase
{
    use RefreshDatabase;

    private Category $robes;
    private Category $sacs;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\RateLimitMiddleware::class,
            \App\Http\Middleware\ApiResponseCache::class,
        ]);
        $this->robes = $this->categorie('Robes');
        $this->sacs = $this->categorie('Sacs');
    }

    private function categorie(string $nom): Category
    {
        return Category::create([
            'nom' => $nom, 'slug' => strtolower($nom), 'est_active' => true,
            'est_populaire' => false, 'ordre_affichage' => 1,
        ]);
    }

    private function produit(string $nom, Category $categorie, array $attributs = []): Produit
    {
        return Produit::create(array_merge([
            'nom' => $nom, 'slug' => \Illuminate\Support\Str::slug($nom), 'description' => 'Desc.',
            'image_principale' => 'produits/x.jpg', 'prix' => 10000, 'categorie_id' => $categorie->id,
            'stock_disponible' => 10, 'seuil_alerte' => 2, 'gestion_stock' => true,
            'est_visible' => true, 'est_populaire' => false, 'est_nouveaute' => false,
        ], $attributs));
    }

    private function voisins(Produit $produit, array $voisins, $calculeLe = null, string $version = 'itemknn_v1'): void
    {
        foreach (array_values($voisins) as $rang => $voisin) {
            RecommandationProduit::create([
                'produit_id' => $produit->id, 'voisin_id' => $voisin->id, 'rang' => $rang + 1,
                'score' => 1 / ($rang + 1), 'version' => $version, 'calcule_le' => $calculeLe ?? now(),
            ]);
        }
    }

    private function pageProduit(Produit $produit): array
    {
        return $this->getJson("/api/client/products/{$produit->slug}/page-data")
            ->assertOk()
            ->json('data');
    }

    public function test_les_voisins_calcules_passent_en_premier_dans_leur_ordre(): void
    {
        $robe = $this->produit('Robe Wax', $this->robes);
        $sac = $this->produit('Sac Raphia', $this->sacs);
        $pochette = $this->produit('Pochette', $this->sacs);
        $autreRobe = $this->produit('Robe Bazin', $this->robes, ['nombre_ventes' => 50]);
        $this->voisins($robe, [$sac, $pochette]);

        $data = $this->pageProduit($robe);

        // Voisins du modèle (d'une autre catégorie : vus ensemble), puis complément par catégorie
        $this->assertSame([$sac->id, $pochette->id, $autreRobe->id], array_column($data['related_products'], 'id'));
        $this->assertSame('itemknn_v1', $data['related_source']);
    }

    public function test_un_voisin_masque_est_ignore(): void
    {
        $robe = $this->produit('Robe Wax', $this->robes);
        $sacMasque = $this->produit('Sac Masque', $this->sacs, ['est_visible' => false]);
        $pochette = $this->produit('Pochette', $this->sacs);
        $this->voisins($robe, [$sacMasque, $pochette]);

        $ids = array_column($this->pageProduit($robe)['related_products'], 'id');

        $this->assertNotContains($sacMasque->id, $ids);
        $this->assertSame($pochette->id, $ids[0]);
    }

    public function test_sans_voisins_regle_de_repli_par_categorie(): void
    {
        $robe = $this->produit('Robe Wax', $this->robes);
        $bazin = $this->produit('Robe Bazin', $this->robes, ['nombre_ventes' => 5]);
        $lin = $this->produit('Robe Lin', $this->robes, ['nombre_ventes' => 20]);
        $this->produit('Sac Raphia', $this->sacs);

        $data = $this->pageProduit($robe);

        $this->assertSame([$lin->id, $bazin->id], array_column($data['related_products'], 'id'));
        $this->assertSame('categorie_v1', $data['related_source']);
    }

    public function test_voisins_trop_anciens_ignores(): void
    {
        $robe = $this->produit('Robe Wax', $this->robes);
        $sac = $this->produit('Sac Raphia', $this->sacs);
        $this->voisins($robe, [$sac], now()->subDays(5)); // calcul arrêté depuis 5 jours (> 72 h)

        $data = $this->pageProduit($robe);

        $this->assertNotContains($sac->id, array_column($data['related_products'], 'id'));
        $this->assertSame('categorie_v1', $data['related_source']);
    }

    public function test_seule_la_version_configuree_est_lue(): void
    {
        $robe = $this->produit('Robe Wax', $this->robes);
        $sac = $this->produit('Sac Raphia', $this->sacs);
        $this->voisins($robe, [$sac], version: 'essai_v2');

        $this->assertSame('categorie_v1', $this->pageProduit($robe)['related_source']);
    }

    public function test_limite_de_huit_produits(): void
    {
        $robe = $this->produit('Robe Wax', $this->robes);
        $sacs = collect(range(1, 10))->map(fn ($i) => $this->produit("Sac {$i}", $this->sacs));
        $this->voisins($robe, $sacs->all());

        $ids = array_column($this->pageProduit($robe)['related_products'], 'id');

        $this->assertSame($sacs->take(8)->pluck('id')->all(), $ids);
    }
}
