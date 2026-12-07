<?php

/*
 * Produits similaires de la fiche produit.
 *
 * Les voisins viennent de la table recommandations_produits, remplie chaque
 * nuit par le module d'analyse. Si elle est vide, trop ancienne (calcul arrêté)
 * ou ne donne pas assez de produits visibles, le site complète avec l'ancienne
 * règle : même catégorie, triés par ventes.
 */
return [
    // Version des voisins à lire (celle qu'écrit le calcul nocturne).
    'version' => env('RECO_VERSION', 'itemknn_v1'),

    // Au-delà de cet âge, les voisins sont ignorés : le calcul ne tourne plus.
    'fraicheur_heures' => (int) env('RECO_FRAICHEUR_HEURES', 72),

    // Nombre de produits similaires renvoyés à la fiche produit.
    'limite' => 8,

    // Étiquette de la règle de repli, enregistrée avec les affichages.
    'version_repli' => 'categorie_v1',
];
