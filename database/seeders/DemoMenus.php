<?php

namespace Database\Seeders;

/**
 * Menus des établissements de démonstration, par slug.
 *
 * Une ligne de plat : [nom, description, prix, groupes d'options (facultatif)] + clés facultatives :
 *   'photos' => clés de photos (database/seeders/demo/photos/{clé}-{n}.jpg) : toutes les photos de chaque clé sont ajoutées, 4 au plus ;
 *   'old'    => ancien prix, affiché barré (promotion) ;
 *   'stock'  => portions restantes ; 'available' => false pour un plat indisponible.
 * Un groupe d'options : [nom, choix minimum, choix maximum, [[option, supplément], …]].
 *
 * Les menus et les prix sont des exemples plausibles, à ajuster avec chaque restaurant
 * (ceux de Wallace reprennent leurs visuels publicitaires).
 */
class DemoMenus
{
    public static function for(string $slug): array
    {
        return self::all()[$slug] ?? [];
    }

    public static function all(): array
    {
        $soda = fn (string $label = 'Boisson') => [$label, 1, 1, [['Coca-Cola', 0], ['Fanta', 0], ['Sprite', 0]]];
        $formule = ['Formule', 0, 1, [['Frites + boisson', 1500]]];
        $sodas = [
            ['Coca-Cola 33 cl', 'Bien frais', 1000, 'photos' => ['coca']],
            ['Fanta 33 cl', 'Orange, bien frais', 1000, 'photos' => ['fanta']],
            ['Sprite 33 cl', 'Citron citron vert', 1000, 'photos' => ['sprite']],
            ['Eau minérale 50 cl', null, 500, 'photos' => ['eau']],
        ];

        return [
            'chez-tantie' => [
                'Plats' => [
                    ['Attiéké poisson braisé', 'Carpe braisée, attiéké, oignons et piment frais', 3500, [
                        ['Taille du poisson', 1, 1, [['Moyen', 0], ['Gros', 1500]]],
                    ], 'stock' => 8, 'photos' => ['attieke-poisson', 'tilapia-braise']],
                    ['Poulet braisé', 'Demi-poulet mariné, braisé au feu de bois', 4000, [
                        ['Accompagnement', 1, 1, [['Attiéké', 0], ['Alloco', 500], ['Frites', 500]]],
                    ], 'stock' => 12, 'photos' => ['poulet-braise']],
                    ['Garba', 'Attiéké et thon frit, piment et oignons', 1000, 'photos' => ['garba']],
                    ['Kedjenou de poulet', 'Poulet mijoté à l’étouffée, servi avec riz ou attiéké', 4500, [
                        ['Accompagnement', 1, 1, [['Riz', 0], ['Attiéké', 0], ['Foutou banane', 500]]],
                    ], 'photos' => ['kedjenou']],
                    ['Sauce graine', 'Sauce graine au poisson fumé et viande de bœuf', 3500, [
                        ['Accompagnement', 1, 1, [['Foutou banane', 0], ['Riz', 0]]],
                    ], 'photos' => ['sauce-graine']],
                    ['Sauce arachide', 'Sauce d’arachide onctueuse au poulet', 3500, [
                        ['Accompagnement', 1, 1, [['Riz', 0], ['Foutou banane', 0]]],
                    ], 'photos' => ['sauce-arachide']],
                ],
                'Grillades' => [
                    ['Choukouya de mouton', 'Mouton grillé, oignons, piment et attiéké', 4000, 'photos' => ['choukouya']],
                    ['Brochettes de bœuf (4)', 'Marinées aux épices, grillées au charbon', 2500, 'photos' => ['brochettes-boeuf']],
                    ['Tilapia braisé', 'Tilapia entier braisé, sauce tomate-oignon', 5000, [
                        ['Accompagnement', 1, 1, [['Attiéké', 0], ['Alloco', 0], ['Frites', 0]]],
                    ], 'photos' => ['tilapia-braise']],
                    ['Poulet bicyclette', 'Poulet fermier braisé entier, à partager', 7500, 'stock' => 4, 'photos' => ['poulet-braise']],
                ],
                'Accompagnements' => [
                    ['Alloco', 'Bananes plantains frites', 1000, 'photos' => ['alloco']],
                    ['Portion d’attiéké', null, 500, 'photos' => ['taboule']],
                    ['Riz blanc', null, 500, 'photos' => ['riz']],
                    ['Frites', null, 1000, 'photos' => ['frites']],
                ],
                'Desserts' => [
                    ['Dêguê', 'Mil au lait caillé sucré, bien frais', 1000, 'photos' => ['mouhalabie']],
                    ['Salade de fruits', 'Mangue, ananas, papaye, pastèque', 1500, 'photos' => ['salade-fruits']],
                    ['Beignets (6)', 'Petits beignets sucrés tout chauds', 500, 'photos' => ['beignets']],
                ],
                'Boissons' => [
                    ['Bissap maison', 'Jus d’hibiscus frais', 500, 'photos' => ['bissap']],
                    ['Gnamakoudji', 'Jus de gingembre frais', 500, 'photos' => ['gingembre']],
                    ['Jus de baobab', 'Bouye onctueux', 700, 'photos' => ['baobab']],
                    ['Coca-Cola 33 cl', null, 700, 'photos' => ['coca']],
                    ['Bière Flag 65 cl', null, 1000, [
                        ['Température', 0, 1, [['Bien glacée', 0], ['Fraîche', 0]]],
                    ], 'photos' => ['biere']],
                    ['Eau minérale 1,5 L', null, 600, 'photos' => ['eau']],
                ],
            ],

            'mr-chawarma' => [
                'Chawarmas' => [
                    ['Chawarma poulet', 'Poulet mariné, crudités, frites, sauce toum', 2500, [
                        ['Pain', 1, 1, [['Pain libanais', 0], ['Baguette', 0]]],
                        ['Sauces', 0, 2, [['Toum (ail)', 0], ['Piquante', 0], ['Mayonnaise', 0]]],
                        ['Supplément', 0, 2, [['Fromage', 500], ['Double viande', 1000]]],
                    ], 'photos' => ['chawarma-poulet', 'chawarma']],
                    ['Chawarma viande', 'Bœuf et agneau épicés, tahiné, persil, oignons', 3000, [
                        ['Pain', 1, 1, [['Pain libanais', 0], ['Baguette', 0]]],
                        ['Supplément', 0, 2, [['Fromage', 500], ['Double viande', 1000]]],
                    ], 'photos' => ['chawarma-viande', 'chawarma']],
                    ['Chawarma mixte', 'Poulet et viande dans le même pain', 3500, 'photos' => ['chawarma', 'chawarma-viande']],
                    ['Chawarma fromage', 'Poulet, fromage fondu, frites dans le pain', 3000, 'photos' => ['chawarma-poulet']],
                    ['Assiette chawarma', 'Chawarma au choix servi à l’assiette avec frites, salade et houmous', 5000, [
                        ['Viande', 1, 1, [['Poulet', 0], ['Viande', 500], ['Mixte', 500]]],
                    ], 'photos' => ['assiette-chawarma', 'houmous']],
                ],
                'Burgers' => [
                    ['Cheeseburger', 'Steak haché, cheddar, salade, tomate, oignons', 3500, [$formule], 'photos' => ['cheeseburger']],
                    ['Burger poulet croustillant', 'Filet pané, coleslaw, sauce maison', 3500, [$formule], 'photos' => ['burger-poulet']],
                    ['Double cheese', 'Deux steaks, double cheddar', 5000, [$formule], 'photos' => ['double-cheese']],
                    ['Burger chawarma', 'Le chawarma poulet dans un pain burger brioché', 4000, [$formule], 'old' => 4500, 'photos' => ['burger-poulet']],
                ],
                'Plats' => [
                    ['Demi-poulet grillé', 'Poulet grillé, frites, toum et salade', 5500, 'photos' => ['poulet-grille']],
                    ['Brochettes kafta', 'Trois brochettes de viande hachée aux herbes, riz ou frites', 5000, [
                        ['Accompagnement', 1, 1, [['Frites', 0], ['Riz', 0]]],
                    ], 'photos' => ['kafta']],
                    ['Escalope panée', 'Escalope de poulet, frites, salade', 5500, 'photos' => ['escalope']],
                    ['Salade César', 'Poulet grillé, parmesan, croûtons', 4500, 'photos' => ['salade-cesar']],
                ],
                'Mezzés' => [
                    ['Houmous', 'Purée de pois chiches, tahiné, huile d’olive', 2500, 'photos' => ['houmous']],
                    ['Taboulé', 'Persil, boulgour, tomate, citron', 2500, 'photos' => ['taboule']],
                    ['Falafels (6)', 'Avec sauce tahiné', 2500, 'photos' => ['falafels']],
                    ['Frites maison', null, 1000, 'photos' => ['frites']],
                ],
                'Petit-déjeuner' => [
                    ['Omelette complète', 'Jambon, fromage, champignons, pain', 2500, 'photos' => ['omelette']],
                    ['Œufs au plat et toasts', null, 2000, 'photos' => ['oeufs-plat']],
                    ['Croissant', null, 800, 'photos' => ['croissant']],
                    ['Café ou thé', null, 1000, [['Boisson', 1, 1, [['Café', 0], ['Thé', 0], ['Café au lait', 200]]]], 'photos' => ['cafe']],
                ],
                'Desserts' => [
                    ['Baklava (4)', 'Feuilleté au miel et aux pistaches', 2000, 'photos' => ['baklava']],
                    ['Crêpe Nutella', null, 2000, 'photos' => ['crepe']],
                    ['Coupe de glace', 'Deux boules au choix', 1500, [
                        ['Parfums', 2, 2, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0], ['Pistache', 300]]],
                    ], 'photos' => ['glace']],
                ],
                'Boissons' => [
                    ['Cocktail de fruits frais', 'Mangue, ananas, passion', 2000, 'photos' => ['cocktail-fruits']],
                    ['Citronnade menthe', null, 1500, 'photos' => ['citronnade']],
                    ['Milkshake', null, 3000, [['Parfum', 1, 1, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0]]]], 'photos' => ['milkshake']],
                    ['Jus d’orange pressé', null, 2000, 'photos' => ['jus-orange']],
                    ...$sodas,
                ],
            ],

            'chawarma-plus' => [
                'Chawarmas' => [
                    ['Chawarma poulet', 'Pain libanais, poulet mariné, toum, cornichons', 3000, 'photos' => ['chawarma-poulet']],
                    ['Chawarma viande', 'Bœuf mariné, tahiné, tomates, oignons persillés', 3500, 'photos' => ['chawarma-viande']],
                    ['Chawarma+ XL', 'La spécialité : mixte poulet-viande, fromage fondu et frites dans le pain', 5000, [
                        ['Sauce', 0, 2, [['Toum', 0], ['Piquante', 0], ['Tahiné', 0]]],
                    ], 'photos' => ['chawarma', 'chawarma-poulet']],
                    ['Assiette chawarma', 'Servie avec frites, houmous et salade', 6000, 'photos' => ['assiette-chawarma']],
                ],
                'Grillades' => [
                    ['Mixed grill', 'Chich taouk, kafta et côtelette d’agneau', 9000, [
                        ['Accompagnement', 1, 1, [['Frites', 0], ['Riz libanais', 0], ['Légumes grillés', 500]]],
                    ], 'photos' => ['mixed-grill', 'kafta']],
                    ['Chich taouk', 'Brochettes de poulet marinées à l’ail et au citron', 6500, [
                        ['Accompagnement', 1, 1, [['Frites', 0], ['Riz libanais', 0]]],
                    ], 'photos' => ['chich-taouk']],
                    ['Kafta', 'Viande hachée aux herbes grillée au charbon', 6000, [
                        ['Accompagnement', 1, 1, [['Frites', 0], ['Riz libanais', 0]]],
                    ], 'photos' => ['kafta']],
                    ['Côtelettes d’agneau', 'Grillées au charbon, sel de Guérande et romarin', 9500, 'stock' => 6, 'photos' => ['cotelettes']],
                ],
                'Pizzas' => [
                    ['Margherita', 'Tomate, mozzarella, basilic', 6000, [['Taille', 1, 1, [['Moyenne', 0], ['Grande', 3000]]]], 'photos' => ['pizza-margherita']],
                    ['Reine', 'Jambon, champignons, mozzarella', 7000, [['Taille', 1, 1, [['Moyenne', 0], ['Grande', 3000]]]], 'photos' => ['pizza-reine']],
                    ['Pizza chawarma', 'Poulet chawarma, oignons, sauce toum', 7500, [['Taille', 1, 1, [['Moyenne', 0], ['Grande', 3000]]]], 'photos' => ['pizza-poulet']],
                ],
                'Mezzés' => [
                    ['Houmous', 'Pois chiches, tahiné, huile d’olive', 3000, 'photos' => ['houmous']],
                    ['Moutabal', 'Caviar d’aubergine au tahiné', 3000, 'photos' => ['moutabal']],
                    ['Fattouch', 'Salade libanaise, pain croustillant, sumac', 3500, 'photos' => ['fattouch']],
                    ['Kebbé (4)', 'Boulettes de boulgour farcies à la viande', 3500, 'photos' => ['kebbe']],
                    ['Assortiment de mezzés', 'Pour 2 à 3 personnes', 9000, 'photos' => ['mezze', 'houmous', 'falafels']],
                ],
                'Desserts' => [
                    ['Baklava (4)', 'Feuilleté au miel et aux pistaches', 2500, 'photos' => ['baklava']],
                    ['Mouhalabié', 'Crème de lait à la fleur d’oranger', 2500, 'photos' => ['mouhalabie']],
                    ['Fondant au chocolat', 'Cœur coulant, boule de glace vanille', 3000, 'available' => false, 'photos' => ['fondant']],
                    ['Knafeh', 'Pâte kadaïf, fromage fondant, sirop de fleur d’oranger', 3500, 'photos' => ['knafeh']],
                ],
                'Boissons' => [
                    ['Cocktail de fruits', 'Mangue, ananas, fraise', 2500, 'photos' => ['cocktail-fruits']],
                    ['Limonade menthe', null, 2000, 'photos' => ['citronnade']],
                    ['Café turc', null, 1500, 'photos' => ['cafe-turc']],
                    ['Thé à la menthe', null, 1500, 'photos' => ['the-menthe']],
                    ['Eau minérale 1,5 L', null, 1500, 'photos' => ['eau']],
                    ['Coca-Cola 33 cl', null, 1000, 'photos' => ['coca']],
                ],
            ],

            'wallace' => [
                'Promos' => [
                    ['Frites + cola', 'Une portion de frites et un cola', 1000, 'old' => 2500, 'photos' => ['frites', 'coca']],
                    ['Wrap poulet épicé + frites + cola', null, 4000, [$soda()], 'old' => 6000, 'photos' => ['wrap-poulet', 'frites']],
                    ['Poulet entier croustillant + frites + cola', null, 6000, [$soda()], 'old' => 7500, 'photos' => ['poulet-croustillant', 'frites']],
                    ['Burger épicé + ailes + frites + 2 colas', 'Burger de poulet épicé, ailes de poulet épicées', 7000, [$soda('Boissons')], 'old' => 12000, 'photos' => ['burger-poulet', 'ailes-poulet', 'frites']],
                ],
                'Menus' => [
                    ['Menu poulet au miel', 'Poulet à la sauce au miel, frites, cola', 3000, [$soda()], 'photos' => ['poulet-miel', 'frites', 'coca']],
                    ['Menu burger épicé', 'Burger de poulet épicé, frites, cola', 4000, [$soda()], 'photos' => ['burger-poulet', 'frites']],
                    ['Menu ailes & popcorn', 'Ailes de poulet épicées, popcorn de poulet, frites, cola', 5500, [$soda()], 'photos' => ['ailes-poulet', 'popcorn-poulet']],
                    ['Menu ailes grillées secrètes', 'Ailes grillées à la recette secrète, frites, cola', 5500, [$soda()], 'photos' => ['ailes-grillees', 'frites']],
                    ['Menu wrap épicé', 'Wrap au poulet épicé, frites, cola', 6000, [$soda()], 'photos' => ['wrap-poulet', 'frites']],
                    ['Menu miel & ailes', 'Poulet à la sauce au miel, ailes épicées, frites, cola', 6000, [$soda()], 'photos' => ['poulet-miel', 'ailes-poulet']],
                    ['Menu cuisse croustillante', 'Cuisse de poulet croustillante, frites, cola', 6000, [$soda()], 'photos' => ['cuisse-poulet', 'frites']],
                    ['Menu 2 cuisses', '2 cuisses de poulet, frites, cola', 6000, [$soda()], 'photos' => ['cuisse-poulet', 'poulet-croustillant']],
                    ['Menu famille', 'Poulet au miel, ailes épicées, popcorn de poulet, frites, 2 colas', 15000, [$soda('Boissons')], 'photos' => ['seau-poulet', 'popcorn-poulet', 'ailes-poulet']],
                ],
                'Burgers & wraps' => [
                    ['Burger poulet épicé', 'Filet croustillant épicé, salade, sauce Wallace', 3000, [$formule], 'photos' => ['burger-poulet']],
                    ['Burger fromage fondant', 'Filet croustillant, cheddar fondu, oignons', 3500, [$formule], 'photos' => ['cheeseburger']],
                    ['Double crispy', 'Deux filets, cheddar, sauce piquante', 4500, [$formule], 'photos' => ['double-cheese']],
                    ['Wrap poulet épicé', 'Tenders épicés, crudités, sauce ail', 3000, 'photos' => ['wrap-poulet']],
                ],
                'Poulet' => [
                    ['Popcorn de poulet', 'Bouchées croustillantes', 2500, [
                        ['Sauce', 0, 1, [['Barbecue', 0], ['Piquante', 0], ['Fromagère', 200]]],
                    ], 'photos' => ['popcorn-poulet']],
                    ['Ailes épicées (8)', null, 3500, 'photos' => ['ailes-poulet']],
                    ['Ailes grillées secrètes (8)', null, 3500, 'photos' => ['ailes-grillees']],
                    ['Cuisses croustillantes (2)', null, 3000, 'photos' => ['cuisse-poulet']],
                    ['Seau 8 morceaux', 'Cuisses et filets croustillants', 9000, 'stock' => 15, 'photos' => ['seau-poulet']],
                ],
                'Accompagnements' => [
                    ['Frites', null, 1000, 'photos' => ['frites']],
                    ['Frites au fromage', 'Nappées de sauce cheddar', 1500, 'photos' => ['frites-fromage']],
                    ['Alloco', null, 1000, 'photos' => ['alloco']],
                    ['Coleslaw', null, 1000, 'photos' => ['coleslaw']],
                ],
                'Desserts' => [
                    ['Sundae', 'Glace vanille, nappage au choix', 1500, [
                        ['Nappage', 1, 1, [['Caramel', 0], ['Chocolat', 0], ['Fraise', 0]]],
                    ], 'photos' => ['sundae']],
                    ['Cornet de glace', null, 1000, 'photos' => ['glace']],
                    ['Cookie', 'Pépites de chocolat', 700, 'photos' => ['cookie']],
                    ['Brownie', null, 1200, 'photos' => ['brownie']],
                ],
                'Boissons' => [
                    ...$sodas,
                    ['Milkshake', null, 2500, [['Parfum', 1, 1, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0]]]], 'photos' => ['milkshake']],
                    ['Jus d’orange', null, 1500, 'photos' => ['jus-orange']],
                ],
            ],

            'moobest' => [
                'Cafés' => [
                    ['Espresso', null, 1500, 'photos' => ['espresso']],
                    ['Cappuccino', null, 2500, [
                        ['Lait', 1, 1, [['Entier', 0], ['Avoine', 500]]],
                        ['Sirop', 0, 1, [['Vanille', 500], ['Caramel', 500], ['Noisette', 500]]],
                    ], 'photos' => ['cappuccino']],
                    ['Latte', null, 2500, [
                        ['Lait', 1, 1, [['Entier', 0], ['Avoine', 500]]],
                        ['Sirop', 0, 1, [['Vanille', 500], ['Caramel', 500], ['Noisette', 500]]],
                    ], 'photos' => ['latte']],
                    ['Mocha', 'Espresso, chocolat, lait mousseux', 3000, 'photos' => ['mocha']],
                    ['Chocolat chaud', 'Chantilly maison', 2500, 'photos' => ['chocolat-chaud']],
                ],
                'Boissons fraîches' => [
                    ['Iced latte', null, 3000, 'photos' => ['iced-latte']],
                    ['Milkshake', null, 3500, [['Parfum', 1, 1, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0], ['Oreo', 500]]]], 'photos' => ['milkshake']],
                    ['Smoothie mangue-passion', null, 3000, 'photos' => ['smoothie']],
                    ['Thé glacé maison', null, 2000, 'photos' => ['the-glace']],
                    ['Jus pressé', null, 2500, [['Fruit', 1, 1, [['Orange', 0], ['Ananas', 0], ['Gingembre', 0]]]], 'photos' => ['jus-orange']],
                    ['Mojito sans alcool', 'Citron vert, menthe, eau pétillante', 3000, 'photos' => ['mojito']],
                ],
                'Brunch' => [
                    ['Formule petit-déjeuner', 'Boisson chaude, jus pressé, viennoiserie', 4500, 'photos' => ['petit-dejeuner', 'croissant']],
                    ['Pancakes', 'Sirop d’érable, fruits frais', 3500, 'photos' => ['pancakes']],
                    ['Avocado toast', 'Pain de campagne, avocat, œuf poché', 4000, 'photos' => ['avocado-toast']],
                    ['Gaufre', 'Sucre glace, chantilly ou Nutella', 2500, 'photos' => ['gaufre']],
                    ['Croissant', null, 1000, 'photos' => ['croissant']],
                    ['Pain au chocolat', null, 1000, 'photos' => ['pain-chocolat']],
                ],
                'Salé' => [
                    ['Club sandwich', 'Poulet, bacon de dinde, œuf, frites', 4500, 'photos' => ['club-sandwich']],
                    ['Panini poulet', 'Poulet, mozzarella, pesto', 4000, 'photos' => ['panini']],
                    ['Bowl poulet', 'Riz, poulet grillé, avocat, légumes croquants', 5000, 'photos' => ['bowl']],
                    ['Quiche lorraine', 'Salade verte', 3500, 'photos' => ['quiche']],
                ],
                'Douceurs' => [
                    ['Crêpe Nutella', null, 2500, 'photos' => ['crepe']],
                    ['Cheesecake', 'Coulis de fruits rouges', 3000, 'stock' => 8, 'photos' => ['cheesecake']],
                    ['Cookie', null, 1000, 'photos' => ['cookie']],
                    ['Brownie', 'Noix de pécan', 1500, 'photos' => ['brownie']],
                    ['Tiramisu', null, 3000, 'old' => 3500, 'photos' => ['tiramisu']],
                ],
            ],

            'picasso' => [
                'Glaces' => [
                    ['Coupe 2 boules', null, 1800, [
                        ['Parfums', 2, 2, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0], ['Coco', 0], ['Mangue', 0], ['Pistache', 300]]],
                    ], 'photos' => ['glace']],
                    ['Coupe 3 boules', 'Avec chantilly', 2500, [
                        ['Parfums', 3, 3, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0], ['Coco', 0], ['Mangue', 0], ['Pistache', 300]]],
                    ], 'photos' => ['glace', 'sundae']],
                    ['Banana split', null, 3500, 'photos' => ['banana-split']],
                    ['Coupe Picasso', '5 boules, fruits frais, chantilly, coulis', 4500, 'photos' => ['coupe-glacee', 'glace']],
                    ['Milkshake glacé', null, 2500, [['Parfum', 1, 1, [['Vanille', 0], ['Chocolat', 0], ['Fraise', 0]]]], 'photos' => ['milkshake']],
                ],
                'Gâteaux à la part' => [
                    ['Forêt noire', null, 1500, 'stock' => 10, 'photos' => ['foret-noire']],
                    ['Fraisier', null, 1500, 'stock' => 6, 'photos' => ['fraisier']],
                    ['Tiramisu', null, 2000, 'photos' => ['tiramisu']],
                    ['Éclair au chocolat', null, 1000, 'photos' => ['eclair']],
                    ['Mille-feuille', null, 1200, 'photos' => ['mille-feuille']],
                    ['Tartelette aux fruits', null, 1500, 'photos' => ['tartelette']],
                    ['Macarons (6)', 'Assortiment de parfums', 3000, 'old' => 3600, 'photos' => ['macarons']],
                ],
                'Gâteaux entiers' => [
                    ['Gâteau individuel', 'L’offre du moment', 3000, 'photos' => ['gateau-chocolat']],
                    ['Gâteau d’anniversaire 8 parts', 'À commander la veille', 12000, [
                        ['Parfum', 1, 1, [['Chocolat', 0], ['Vanille-fraise', 0], ['Forêt noire', 0]]],
                        ['Bougies', 0, 1, [['Bougies chiffres', 1000]]],
                    ], 'photos' => ['gateau-anniversaire', 'gateau-chocolat']],
                    ['Cheesecake entier', '8 parts, coulis de fruits rouges', 15000, 'photos' => ['cheesecake']],
                ],
                'Viennoiseries & salé' => [
                    ['Croissant', null, 500, 'photos' => ['croissant']],
                    ['Pain au chocolat', null, 600, 'photos' => ['pain-chocolat']],
                    ['Pizza individuelle', null, 2000, 'photos' => ['pizza-margherita']],
                    ['Friand à la viande', null, 1000, 'photos' => ['friand']],
                    ['Quiche lorraine', null, 1500, 'photos' => ['quiche']],
                ],
                'Boissons' => [
                    ['Jus naturel', null, 1000, [['Fruit', 1, 1, [['Bissap', 0], ['Gingembre', 0], ['Baobab', 0]]]], 'photos' => ['bissap', 'gingembre']],
                    ['Chocolat chaud', null, 1500, 'photos' => ['chocolat-chaud']],
                    ['Cappuccino', null, 1500, 'photos' => ['cappuccino']],
                    ['Café', null, 1000, 'photos' => ['espresso']],
                    ['Eau minérale 50 cl', null, 500, 'photos' => ['eau']],
                ],
            ],
        ];
    }
}
