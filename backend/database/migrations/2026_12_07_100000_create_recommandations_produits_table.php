<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voisins de chaque produit, calculés hors du site par le module d'analyse
 * (dépôt ndworld-intelligence : ItemKNN de session hybride).
 *
 * Le site ne fait que lire cette table. Le calcul la remplace en entier pour
 * une version donnée, dans une seule transaction : le site voit toujours un
 * jeu de voisins complet, jamais un calcul à moitié écrit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommandations_produits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produit_id')->constrained('produits')->cascadeOnDelete();
            $table->foreignId('voisin_id')->constrained('produits')->cascadeOnDelete();
            $table->unsignedSmallInteger('rang');
            $table->double('score');
            $table->string('version', 40);
            $table->timestamp('calcule_le');

            $table->unique(['version', 'produit_id', 'voisin_id']);
            $table->index(['produit_id', 'version', 'rang']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommandations_produits');
    }
};
