<?php

return [
    'forbidden_role' => 'Votre type de compte ne permet pas d’accéder à cette ressource.',
    'logged_out' => 'Déconnecté.',
    'store_exists' => 'Vous avez déjà un magasin.',
    'store_missing' => 'Vous n’avez pas encore créé votre magasin.',
    'glb_invalid' => 'Le modèle 3D doit être un fichier GLB valide (glTF 2.0 binaire).',
    'product_in_use' => 'Ce produit est utilisé dans des designs ou des demandes. Dépubliez-le au lieu de le supprimer.',
    'last_image' => 'Un produit publié doit garder au moins une image.',
    'cannot_publish' => 'Le produit n’est pas prêt à être publié.',
    'opening_outside_wall' => 'L’ouverture dépasse la longueur du mur.',
    'opening_too_tall' => 'L’ouverture est plus haute que la pièce.',
    'placement_invalid' => 'Ce meuble ne peut pas être placé ici.',
    'product_unavailable' => 'Ce produit n’est pas disponible.',
    'over_budget' => 'Le design dépasse le budget de :amount DZD.',
    'inquiry_empty' => 'Ce design ne contient aucun produit disponible.',
    'glb_no_geometry' => 'Le modèle 3D ne contient aucune géométrie.',
    'glb_wrong_size' => 'Le modèle 3D mesure :measured cm alors que le produit fait :expected cm. Exportez le modèle en mètres, à taille réelle.',
    'design' => [
        'no_products' => 'Les magasins choisis n’ont aucun produit dans la catégorie « :category ».',
        'budget_too_low' => 'Budget insuffisant : l’article le moins cher de « :category » coûte :min_price DZD. Augmentez le budget, ajoutez des magasins ou retirez des catégories.',
        'does_not_fit' => 'Aucun « :category » des magasins choisis ne rentre dans cette pièce. Vérifiez les dimensions et les ouvertures, ou ajoutez des magasins.',
        'engine_error' => 'Le design n’a pas pu être généré. Réessayez.',
        'bad_request' => 'Le design n’a pas pu être généré. Réessayez.',
    ],
];
