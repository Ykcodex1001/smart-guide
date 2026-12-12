<?php

return [
    'forbidden_role' => 'Your account type cannot access this resource.',
    'logged_out' => 'Logged out.',
    'store_exists' => 'You already have a store.',
    'store_missing' => 'You have not created your store yet.',
    'glb_invalid' => 'The 3D model must be a valid GLB (glTF 2.0 binary) file.',
    'product_in_use' => 'This product is used in saved designs or inquiries. Unpublish it instead of deleting it.',
    'last_image' => 'A published product must keep at least one image.',
    'cannot_publish' => 'The product is not ready to be published.',
    'opening_outside_wall' => 'The opening goes past the end of its wall.',
    'opening_too_tall' => 'The opening is taller than the room.',
    'placement_invalid' => 'This furniture cannot be placed here.',
    'product_unavailable' => 'This product is not available.',
    'over_budget' => 'The design is :amount DZD over budget.',
    'inquiry_empty' => 'This design has no available products to inquire about.',
    'glb_no_geometry' => 'The 3D model contains no geometry.',
    'glb_wrong_size' => 'The 3D model measures :measured cm but the product is :expected cm. Export the model in meters at real size.',
    'design' => [
        'no_products' => 'The selected stores have no products in the category ":category".',
        'budget_too_low' => 'The budget is too low: the cheapest item in ":category" costs :min_price DZD. Increase the budget, add stores or remove categories.',
        'does_not_fit' => 'No ":category" from the selected stores fits in this room. Check the dimensions and openings, or add stores.',
        'engine_error' => 'The design could not be generated. Please try again.',
        'bad_request' => 'The design could not be generated. Please try again.',
    ],
];
