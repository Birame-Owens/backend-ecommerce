<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Client;
use App\Models\Evenement;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportAnalytiqueTest extends TestCase
{
    use RefreshDatabase;

    // Pas de withoutMiddleware : la chaîne complète (limitation de débit,
    // audit, en-têtes) doit accepter une réponse en flux, comme en production.

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'statut' => 'actif']);
    }

    private function produit(): Produit
    {
        $category = Category::create([
            'nom' => 'Robes', 'slug' => 'robes-' . uniqid(),
            'est_active' => true, 'est_populaire' => false, 'ordre_affichage' => 1,
        ]);

        return Produit::create([
            'nom' => 'Robe Test', 'slug' => 'robe-' . uniqid(),
            'description' => 'Desc.', 'image_principale' => 'produits/default-product.jpg',
            'prix' => 20000, 'categorie_id' => $category->id,
            'stock_disponible' => 10, 'seuil_alerte' => 2, 'gestion_stock' => true,
            'est_visible' => true, 'est_populaire' => false, 'est_nouveaute' => false,
        ]);
    }

    /** @return array<int, array<string, string>> */
    private function lireCsv(string $contenu): array
    {
        $lignes = array_map('str_getcsv', preg_split('/\R/', trim($contenu)));
        $entete = array_shift($lignes);

        return array_map(fn ($l) => array_combine($entete, $l), $lignes);
    }

    public function test_export_requiert_un_admin(): void
    {
        $this->getJson('/api/admin/exports/evenements')->assertStatus(401);
        $this->getJson('/api/admin/exports/catalogue')->assertStatus(401);

        $client = User::factory()->create(['role' => 'client', 'statut' => 'actif']);
        $this->actingAs($client, 'sanctum')->getJson('/api/admin/exports/evenements')->assertStatus(403);
    }

    public function test_evenements_pseudonymises_et_dates_a_la_milliseconde(): void
    {
        $produit = $this->produit();
        Evenement::insert([
            'session_id' => 'cookie-visiteur-reel', 'empreinte' => 'empreinte-reelle',
            'appareil' => 'mobile', 'type' => 'vue_produit',
            'produit_id' => $produit->id, 'categorie_id' => $produit->categorie_id,
            'metadata' => json_encode(['source' => 'accueil']),
            'created_at' => '2026-11-30 10:15:42.123',
        ]);

        $reponse = $this->actingAs($this->admin(), 'sanctum')->get('/api/admin/exports/evenements');

        $reponse->assertOk();
        $this->assertStringContainsString('text/csv', $reponse->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $reponse->headers->get('Content-Disposition'));

        $contenu = $reponse->streamedContent();
        $this->assertStringNotContainsString('cookie-visiteur-reel', $contenu);
        $this->assertStringNotContainsString('empreinte-reelle', $contenu);

        $lignes = $this->lireCsv($contenu);
        $this->assertCount(1, $lignes);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $lignes[0]['visiteur']);
        $this->assertSame('', $lignes[0]['client']);
        $this->assertSame('vue_produit', $lignes[0]['type']);
        $this->assertSame((string) $produit->id, $lignes[0]['produit_id']);
        $this->assertSame('2026-11-30T10:15:42.123Z', $lignes[0]['horodatage']);
        $this->assertSame(['source' => 'accueil'], json_decode($lignes[0]['metadata'], true));
    }

    public function test_pseudonyme_stable_et_comptes_internes_marques(): void
    {
        $equipe = Client::create([
            'nom' => 'Test', 'prenom' => 'Equipe', 'telephone' => '+221770000000',
            'email' => 'equipe@example.com', 'ville' => 'Dakar',
        ]);
        config(['services.export_analytique.clients_internes' => [$equipe->id]]);
        $t = '2026-11-30 10:00:00';
        // Le visiteur « equipe » s'est connecté une fois avec le compte interne :
        // tous ses événements, même anonymes, sont marqués internes.
        Evenement::create(['session_id' => 'equipe', 'type' => 'page_vue', 'created_at' => $t]);
        Evenement::create(['session_id' => 'equipe', 'client_id' => $equipe->id, 'type' => 'connexion', 'created_at' => $t]);
        Evenement::create(['session_id' => 'public', 'type' => 'page_vue', 'created_at' => $t]);

        $admin = $this->admin();
        $premier = $this->lireCsv($this->actingAs($admin, 'sanctum')->get('/api/admin/exports/evenements')->streamedContent());
        $second = $this->lireCsv($this->actingAs($admin, 'sanctum')->get('/api/admin/exports/evenements')->streamedContent());

        $this->assertSame(array_column($premier, 'visiteur'), array_column($second, 'visiteur'));
        $this->assertSame(['1', '1', '0'], array_column($premier, 'interne'));
        $this->assertSame($premier[0]['visiteur'], $premier[1]['visiteur']);
        $this->assertNotSame($premier[0]['visiteur'], $premier[2]['visiteur']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $premier[1]['client']);
    }

    public function test_filtre_par_dates(): void
    {
        Evenement::insert([
            ['session_id' => 'a', 'type' => 'page_vue', 'created_at' => '2026-11-01 08:00:00'],
            ['session_id' => 'b', 'type' => 'page_vue', 'created_at' => '2026-11-15 23:59:59.500'],
            ['session_id' => 'c', 'type' => 'page_vue', 'created_at' => '2026-11-16 00:00:00'],
        ]);

        $contenu = $this->actingAs($this->admin(), 'sanctum')
            ->get('/api/admin/exports/evenements?date_debut=2026-11-10&date_fin=2026-11-15')
            ->streamedContent();

        $this->assertSame(['2026-11-15T23:59:59.500Z'], array_column($this->lireCsv($contenu), 'horodatage'));
    }

    public function test_en_tetes_de_limitation_sur_la_reponse_en_flux(): void
    {
        $reponse = $this->actingAs($this->admin(), 'sanctum')->get('/api/admin/exports/catalogue');

        $reponse->assertOk();
        $this->assertSame('120', $reponse->headers->get('X-RateLimit-Limit'));
        $this->assertNotNull($reponse->headers->get('X-RateLimit-Remaining'));
    }

    public function test_catalogue_avec_categorie(): void
    {
        $produit = $this->produit();

        $contenu = $this->actingAs($this->admin(), 'sanctum')->get('/api/admin/exports/catalogue')->streamedContent();
        $lignes = $this->lireCsv($contenu);

        $this->assertCount(1, $lignes);
        $this->assertSame((string) $produit->id, $lignes[0]['produit_id']);
        $this->assertSame('Robes', $lignes[0]['categorie_nom']);
        $this->assertSame('1', $lignes[0]['est_visible']);
    }
}
