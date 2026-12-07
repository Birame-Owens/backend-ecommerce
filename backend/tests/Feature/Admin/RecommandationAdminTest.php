<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Evenement;
use App\Models\Produit;
use App\Models\RecommandationProduit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecommandationAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'statut' => 'actif']);
    }

    private function categorie(string $nom): Category
    {
        return Category::create([
            'nom' => $nom, 'slug' => Str::slug($nom) . '-' . uniqid(),
            'est_active' => true, 'est_populaire' => false, 'ordre_affichage' => 1,
        ]);
    }

    private function produit(string $nom, Category $categorie, bool $visible = true): Produit
    {
        return Produit::create([
            'nom' => $nom, 'slug' => Str::slug($nom) . '-' . uniqid(), 'description' => 'Desc.',
            'image_principale' => 'produits/x.jpg', 'prix' => 10000, 'categorie_id' => $categorie->id,
            'stock_disponible' => 10, 'seuil_alerte' => 2, 'gestion_stock' => true,
            'est_visible' => $visible, 'est_populaire' => false, 'est_nouveaute' => false,
        ]);
    }

    private function voisin(Produit $p, Produit $v, int $rang, float $score, $quand = null, string $version = 'itemknn_v1'): void
    {
        RecommandationProduit::create([
            'produit_id' => $p->id, 'voisin_id' => $v->id, 'rang' => $rang, 'score' => $score,
            'version' => $version, 'calcule_le' => $quand ?? now(),
        ]);
    }

    private function evenement(string $type, string $version, string $source = 'produits_similaires'): void
    {
        Evenement::insert([
            'session_id' => 'v-' . uniqid(), 'type' => $type,
            'metadata' => json_encode(['source' => $source, 'version' => $version]),
            'created_at' => now()->subDay(),
        ]);
    }

    public function test_reserve_aux_admins(): void
    {
        $this->getJson('/api/admin/recommandations')->assertStatus(401);

        $client = User::factory()->create(['role' => 'client', 'statut' => 'actif']);
        $this->actingAs($client, 'sanctum')->getJson('/api/admin/recommandations')->assertStatus(403);
    }

    public function test_voisins_par_produit_dans_leur_ordre(): void
    {
        $robes = $this->categorie('Robes');
        $sacs = $this->categorie('Sacs');
        $robe = $this->produit('Robe Wax', $robes);
        $sac = $this->produit('Sac Raphia', $sacs);
        $bazin = $this->produit('Robe Bazin', $robes);
        $masque = $this->produit('Pochette masquée', $sacs, visible: false);
        $this->voisin($robe, $sac, 1, 0.42);
        $this->voisin($robe, $bazin, 2, 0.2);
        $this->voisin($robe, $masque, 3, 0.1);
        $this->voisin($robe, $sac, 1, 0.9, version: 'essai_v2'); // autre version : ignorée

        $data = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/admin/recommandations')->assertOk()->json('data');

        $this->assertSame('itemknn_v1', $data['version']);
        $this->assertFalse($data['est_perime']);
        $this->assertSame(1, $data['nb_produits']);
        $this->assertSame(3, $data['nb_voisins']);

        $ligne = $data['produits'][0];
        $this->assertSame($robe->id, $ligne['produit']['id']);
        $this->assertSame('Robes', $ligne['produit']['categorie']);
        $this->assertSame([$sac->id, $bazin->id, $masque->id], array_column(array_column($ligne['voisins'], 'produit'), 'id'));
        $this->assertSame([false, true, false], array_column($ligne['voisins'], 'meme_categorie'));
        $this->assertEquals(0.42, $ligne['voisins'][0]['score']);
        $this->assertFalse($ligne['voisins'][2]['produit']['est_visible']);
    }

    public function test_calcul_perime_signale(): void
    {
        $robes = $this->categorie('Robes');
        $this->voisin($this->produit('A', $robes), $this->produit('B', $robes), 1, 0.5, now()->subDays(4));

        $data = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/admin/recommandations')->assertOk()->json('data');

        $this->assertTrue($data['est_perime']);
    }

    public function test_table_vide(): void
    {
        $data = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/admin/recommandations')->assertOk()->json('data');

        $this->assertNull($data['calcule_le']);
        $this->assertTrue($data['est_perime']);
        $this->assertSame([], $data['produits']);
    }

    public function test_taux_de_clic_par_origine(): void
    {
        foreach (range(1, 4) as $_) {
            $this->evenement('reco_affichee', 'itemknn_v1');
        }
        $this->evenement('clic_reco', 'itemknn_v1');
        $this->evenement('reco_affichee', 'categorie_v1');
        $this->evenement('reco_affichee', 'categorie_v1');
        $this->evenement('reco_affichee', 'itemknn_v1', source: 'panier'); // autre bloc : ignoré

        $clics = collect($this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/admin/recommandations')->assertOk()->json('data.clics'))->keyBy('version');

        $this->assertSame(4, $clics['itemknn_v1']['affichages']);
        $this->assertSame(1, $clics['itemknn_v1']['clics']);
        $this->assertEquals(25, $clics['itemknn_v1']['taux']);
        $this->assertSame(2, $clics['categorie_v1']['affichages']);
        $this->assertSame(0, $clics['categorie_v1']['clics']);
    }
}
