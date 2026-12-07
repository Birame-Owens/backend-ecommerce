<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un voisin recommandé pour un produit. Écrit par le module d'analyse
 * (ndworld-intelligence), lu par le site : voir la migration de la table.
 */
class RecommandationProduit extends Model
{
    protected $table = 'recommandations_produits';

    public $timestamps = false;

    protected $fillable = ['produit_id', 'voisin_id', 'rang', 'score', 'version', 'calcule_le'];

    protected $casts = [
        'rang' => 'integer',
        'score' => 'float',
        'calcule_le' => 'datetime',
    ];

    public function voisin()
    {
        return $this->belongsTo(Produit::class, 'voisin_id');
    }
}
