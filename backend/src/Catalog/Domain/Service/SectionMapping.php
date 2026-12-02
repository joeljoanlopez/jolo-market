<?php

declare(strict_types=1);

namespace App\Catalog\Domain\Service;

use App\Catalog\Domain\Model\Section;
use App\Catalog\Domain\ValueObject\CategoryPath;
use App\Catalog\Domain\ValueObject\SupermarketId;

/**
 * Turns a supermarket's category path into a section by its longest matching prefix of whole
 * segments (PD-91). A missing or unknown path is "other". It is applied when a product is read,
 * so extending these rules moves the items already in lists.
 */
final readonly class SectionMapping
{
    /**
     * The categories of the dummy catalog (E8, PD-116). The dummy sources use the real chains'
     * ids, so these rules apply to all three.
     *
     * @var list<array{list<string>, Section}>
     */
    private const array DUMMY_RULES = [
        [['Fruta y verdura'], Section::FRUIT_AND_VEGETABLES],
        [['Panadería'], Section::BAKERY],
        [['Carne y pescado'], Section::MEAT_AND_FISH],
        [['Carne y pescado', 'Embutidos'], Section::DELI_AND_CHEESE],
        [['Lácteos y huevos'], Section::DAIRY_AND_EGGS],
        [['Lácteos y huevos', 'Quesos'], Section::DELI_AND_CHEESE],
        [['Despensa'], Section::PANTRY],
        [['Bebidas'], Section::DRINKS],
        [['Limpieza y hogar'], Section::HOUSEHOLD],
        [['Cuidado personal'], Section::PERSONAL_CARE],
    ];

    /**
     * Rules of each chain's own category tree, on top of the dummy ones. Where a top category
     * mixes sections, the more specific prefix wins. Non-food products (books, toys, stationery,
     * DIY, garden) have no rule and stay in "other" (PD-165); chilled prepared dishes and
     * Christmas sweets go to the pantry (PD-166).
     *
     * @var array<string, list<array{list<string>, Section}>>
     */
    private const array CHAIN_RULES = [
        'mercadona' => [
            [['Aceite, especias y salsas'], Section::PANTRY],
            [['Agua y refrescos'], Section::DRINKS],
            [['Aperitivos'], Section::PANTRY],
            [['Arroz, legumbres y pasta'], Section::PANTRY],
            [['Azúcar, caramelos y chocolate'], Section::PANTRY],
            [['Bebé'], Section::BABY],
            [['Bodega'], Section::DRINKS],
            [['Cacao, café e infusiones'], Section::PANTRY],
            [['Carne'], Section::MEAT_AND_FISH],
            [['Carne', 'Carne congelada'], Section::FROZEN],
            [['Carne', 'Empanados y elaborados', 'Empanados y rebozados congelados'], Section::FROZEN],
            [['Cereales y galletas'], Section::PANTRY],
            [['Charcutería y quesos'], Section::DELI_AND_CHEESE],
            [['Congelados'], Section::FROZEN],
            [['Conservas, caldos y cremas'], Section::PANTRY],
            [['Cuidado del cabello'], Section::PERSONAL_CARE],
            [['Cuidado facial y corporal'], Section::PERSONAL_CARE],
            [['Fitoterapia y parafarmacia'], Section::PERSONAL_CARE],
            [['Huevos, leche y mantequilla'], Section::DAIRY_AND_EGGS],
            [['Maquillaje'], Section::PERSONAL_CARE],
            [['Marisco y pescado'], Section::MEAT_AND_FISH],
            [['Mascotas'], Section::PETS],
            [['Panadería y pastelería'], Section::BAKERY],
            [['Panadería y pastelería', 'Harina y preparado repostería'], Section::PANTRY],
            [['Panadería y pastelería', 'Velas y decoración'], Section::HOUSEHOLD],
            [['Pizzas y platos preparados'], Section::PANTRY],
            [['Postres y yogures'], Section::DAIRY_AND_EGGS],
            [['Zumos'], Section::DRINKS],
        ],
        'bonpreu' => [
            [['Alimentació'], Section::PANTRY],
            [['Alimentació', 'Fleca i brioixeria'], Section::BAKERY],
            [['Begudes'], Section::DRINKS],
            [['Celler'], Section::DRINKS],
            [['Congelats'], Section::FROZEN],
            [['Cura personal'], Section::PERSONAL_CARE],
            [['Dietes, intoleràncies i estils de vida'], Section::PANTRY],
            [['Dietes, intoleràncies i estils de vida', 'Ecològics', 'Begudes'], Section::DRINKS],
            [['Dietes, intoleràncies i estils de vida', 'Ecològics', 'Neteja i llar'], Section::HOUSEHOLD],
            [['Dietes, intoleràncies i estils de vida', 'Nutrició esportiva', 'Begudes'], Section::DRINKS],
            [
                ['Dietes, intoleràncies i estils de vida', 'Per a necessitats alimentàries específiques', 'Sense lactosa', 'Formatges i iogurts sense lactosa'],
                Section::DAIRY_AND_EGGS,
            ],
            [['Espai mascotes'], Section::PETS],
            [['Frescos', 'Capricis per al paladar'], Section::PANTRY],
            [['Frescos', 'Capricis per al paladar', 'Capricis de formatge'], Section::DELI_AND_CHEESE],
            [['Frescos', 'Capricis per al paladar', 'Capricis de xarcuteria'], Section::DELI_AND_CHEESE],
            [['Frescos', 'Carnisseria'], Section::MEAT_AND_FISH],
            [['Frescos', 'Fleca'], Section::BAKERY],
            [['Frescos', 'Formatges'], Section::DELI_AND_CHEESE],
            [['Frescos', 'Fruites i verdures'], Section::FRUIT_AND_VEGETABLES],
            [['Frescos', 'Peixateria'], Section::MEAT_AND_FISH],
            [['Frescos', 'Pizzes i focaccies'], Section::PANTRY],
            [['Frescos', 'Plats preparats'], Section::PANTRY],
            [['Frescos', 'Taulells', 'Carnisseria'], Section::MEAT_AND_FISH],
            [['Frescos', 'Taulells', 'Fleca'], Section::BAKERY],
            [['Frescos', 'Taulells', 'Formatgeria'], Section::DELI_AND_CHEESE],
            [['Frescos', 'Taulells', 'La nostra fleca'], Section::BAKERY],
            [['Frescos', 'Taulells', 'Peixateria'], Section::MEAT_AND_FISH],
            [['Frescos', 'Taulells', 'Xarcuteria'], Section::DELI_AND_CHEESE],
            [['Frescos', 'Xarcuteria'], Section::DELI_AND_CHEESE],
            [['Làctics i ous'], Section::DAIRY_AND_EGGS],
            [['Nadal'], Section::PANTRY],
            [['Nadal', 'Complements nadalencs'], Section::OTHER],
            [['Nadal', 'Decoració nadalenca'], Section::OTHER],
            [['Nadal', 'Especialitats', 'Especialitats xarcuteria'], Section::DELI_AND_CHEESE],
            [['Nadal', 'Jocs i joguines'], Section::OTHER],
            [['Nadons'], Section::BABY],
            [['Neteja de la llar'], Section::HOUSEHOLD],
            [['Parafarmàcia'], Section::PERSONAL_CARE],
            [['Parafarmàcia', 'Puericultura'], Section::BABY],
            [['Per la llar', 'Ambientadors'], Section::HOUSEHOLD],
            [['Per la llar', 'Espelmes'], Section::HOUSEHOLD],
            [['Per la llar', 'Insecticides'], Section::HOUSEHOLD],
            [['Per la llar', 'Parament de la llar'], Section::HOUSEHOLD],
            [['Per la llar', 'Pel foc'], Section::HOUSEHOLD],
            [['Per la llar', 'Petit electrodomèstic'], Section::HOUSEHOLD],
            [['Per la llar', 'Tèxtil'], Section::HOUSEHOLD],
        ],
        'aldi' => [
            [['Aperitivos'], Section::PANTRY],
            [['Bebé e infantil'], Section::BABY],
            [['Bebidas alcohólicas'], Section::DRINKS],
            [['Café, cacao e infusiones'], Section::PANTRY],
            [['Carne fresca'], Section::MEAT_AND_FISH],
            [['Charcutería'], Section::DELI_AND_CHEESE],
            [['Chocolates y dulces'], Section::PANTRY],
            [['Congelados'], Section::FROZEN],
            [['Desayuno'], Section::PANTRY],
            [['Dulces de Navidad'], Section::PANTRY],
            [['Mascotas'], Section::PETS],
            [['Panadería y bollería'], Section::BAKERY],
            [['Pescado'], Section::MEAT_AND_FISH],
            [['Platos preparados y pizzas'], Section::PANTRY],
            [['Productos gourmet'], Section::PANTRY],
            [['Productos gourmet', 'Carnes gourmet'], Section::MEAT_AND_FISH],
            [['Productos gourmet', 'Embutidos gourmet'], Section::DELI_AND_CHEESE],
            [['Productos gourmet', 'Mariscos y pescados gourmet'], Section::MEAT_AND_FISH],
            [['Productos gourmet', 'Quesos gourmet'], Section::DELI_AND_CHEESE],
            [['Quesos'], Section::DELI_AND_CHEESE],
        ],
    ];

    public function sectionOf(SupermarketId $supermarketId, ?CategoryPath $category): Section
    {
        if (null === $category || !\array_key_exists($supermarketId->value(), self::CHAIN_RULES)) {
            return Section::OTHER;
        }

        $segments = $category->segments();
        $section = Section::OTHER;
        $longest = 0;
        foreach ([...self::DUMMY_RULES, ...self::CHAIN_RULES[$supermarketId->value()]] as [$prefix, $candidate]) {
            $length = \count($prefix);
            if ($length > $longest && \array_slice($segments, 0, $length) === $prefix) {
                $section = $candidate;
                $longest = $length;
            }
        }

        return $section;
    }
}
