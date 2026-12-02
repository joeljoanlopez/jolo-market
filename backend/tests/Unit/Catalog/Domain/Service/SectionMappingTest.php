<?php

declare(strict_types=1);

namespace App\Tests\Unit\Catalog\Domain\Service;

use App\Catalog\Domain\Model\Section;
use App\Catalog\Domain\Service\SectionMapping;
use App\Catalog\Domain\ValueObject\CategoryPath;
use App\Catalog\Domain\ValueObject\SupermarketId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SectionMappingTest extends TestCase
{
    #[Test]
    public function it_maps_a_category_by_its_top_category(): void
    {
        self::assertSame(Section::DAIRY_AND_EGGS, $this->sectionOf('mercadona', ['Lácteos y huevos', 'Leche']));
    }

    #[Test]
    public function it_maps_a_category_by_its_longest_matching_prefix(): void
    {
        self::assertSame(Section::DELI_AND_CHEESE, $this->sectionOf('aldi', ['Lácteos y huevos', 'Quesos']));
        self::assertSame(Section::DELI_AND_CHEESE, $this->sectionOf('bonpreu', ['Carne y pescado', 'Embutidos']));
        self::assertSame(Section::MEAT_AND_FISH, $this->sectionOf('bonpreu', ['Carne y pescado', 'Pollo']));
    }

    #[Test]
    public function it_matches_whole_segments_only(): void
    {
        self::assertSame(Section::DAIRY_AND_EGGS, $this->sectionOf('mercadona', ['Lácteos y huevos', 'Quesos frescos']));
    }

    #[Test]
    public function a_product_without_category_is_in_other(): void
    {
        self::assertSame(Section::OTHER, new SectionMapping()->sectionOf(SupermarketId::fromString('mercadona'), null));
    }

    #[Test]
    public function an_unknown_category_is_in_other(): void
    {
        self::assertSame(Section::OTHER, $this->sectionOf('mercadona', ['Juguetes', 'Puzles']));
    }

    #[Test]
    public function a_category_of_another_supermarket_is_unknown(): void
    {
        self::assertSame(Section::OTHER, $this->sectionOf('lidl', ['Lácteos y huevos', 'Leche']));
    }

    /**
     * Every dummy product gets a real section (PD-116). The dummy chains share these paths.
     *
     * @param list<string> $path
     */
    #[Test]
    #[DataProvider('dummyCategories')]
    public function it_maps_every_dummy_catalog_category(array $path, Section $expected): void
    {
        foreach (['mercadona', 'bonpreu', 'aldi'] as $supermarket) {
            self::assertSame($expected, $this->sectionOf($supermarket, $path), $supermarket);
        }
    }

    /**
     * @return iterable<string, array{list<string>, Section}>
     */
    public static function dummyCategories(): iterable
    {
        yield 'milk' => [['Lácteos y huevos', 'Leche'], Section::DAIRY_AND_EGGS];
        yield 'cheese' => [['Lácteos y huevos', 'Quesos'], Section::DELI_AND_CHEESE];
        yield 'oils' => [['Despensa', 'Aceites'], Section::PANTRY];
        yield 'water' => [['Bebidas', 'Agua'], Section::DRINKS];
        yield 'fruit' => [['Fruta y verdura', 'Fruta'], Section::FRUIT_AND_VEGETABLES];
        yield 'bread' => [['Panadería', 'Pan'], Section::BAKERY];
        yield 'chicken' => [['Carne y pescado', 'Pollo'], Section::MEAT_AND_FISH];
        yield 'cured sausage' => [['Carne y pescado', 'Embutidos'], Section::DELI_AND_CHEESE];
        yield 'detergent' => [['Limpieza y hogar', 'Detergente'], Section::HOUSEHOLD];
        yield 'shower gel' => [['Cuidado personal', 'Gel'], Section::PERSONAL_CARE];
    }

    /**
     * @param list<string> $path
     */
    #[Test]
    #[DataProvider('realCategories')]
    public function it_maps_the_categories_of_the_real_chains(string $supermarket, array $path, Section $expected): void
    {
        self::assertSame($expected, $this->sectionOf($supermarket, $path));
    }

    /**
     * A sample of each chain, taken from `app:catalog:unmapped-categories` on the real catalog
     * and from the recorded fixtures (PD-165, PD-166).
     *
     * @return iterable<string, array{string, list<string>, Section}>
     */
    public static function realCategories(): iterable
    {
        // Fixtures.
        yield 'mercadona fixture oils' => ['mercadona', ['Aceite, especias y salsas', 'Aceite, vinagre y sal'], Section::PANTRY];
        yield 'mercadona fixture beer' => ['mercadona', ['Bodega', 'Cerveza'], Section::DRINKS];
        yield 'mercadona fixture fruit' => ['mercadona', ['Fruta y verdura', 'Fruta'], Section::FRUIT_AND_VEGETABLES];
        yield 'bonpreu fixture dairy' => ['bonpreu', ['Làctics i ous'], Section::DAIRY_AND_EGGS];
        yield 'bonpreu fixture fresh top category' => ['bonpreu', ['Frescos'], Section::OTHER];

        // Mercadona.
        yield 'mercadona pasta' => ['mercadona', ['Arroz, legumbres y pasta', 'Arroz', 'Arroz'], Section::PANTRY];
        yield 'mercadona water' => ['mercadona', ['Agua y refrescos', 'Agua', 'Agua sin gas'], Section::DRINKS];
        yield 'mercadona juice' => ['mercadona', ['Zumos', 'Naranja', 'Naranja'], Section::DRINKS];
        yield 'mercadona wine' => ['mercadona', ['Bodega', 'Vino tinto', 'Rioja'], Section::DRINKS];
        yield 'mercadona chicken' => ['mercadona', ['Carne', 'Aves y pollo', 'Pollo'], Section::MEAT_AND_FISH];
        yield 'mercadona frozen meat' => ['mercadona', ['Carne', 'Carne congelada', 'Carne congelada'], Section::FROZEN];
        yield 'mercadona frozen breaded' => ['mercadona', ['Carne', 'Empanados y elaborados', 'Empanados y rebozados congelados'], Section::FROZEN];
        yield 'mercadona fresh breaded' => ['mercadona', ['Carne', 'Empanados y elaborados', 'Empanados y elaborados'], Section::MEAT_AND_FISH];
        yield 'mercadona fish' => ['mercadona', ['Marisco y pescado', 'Pescado fresco', 'Salmón'], Section::MEAT_AND_FISH];
        yield 'mercadona cured ham' => ['mercadona', ['Charcutería y quesos', 'Jamón serrano', 'Jamón serrano'], Section::DELI_AND_CHEESE];
        yield 'mercadona eggs and milk' => ['mercadona', ['Huevos, leche y mantequilla', 'Huevos', 'Huevos'], Section::DAIRY_AND_EGGS];
        yield 'mercadona yogurt' => ['mercadona', ['Postres y yogures', 'Yogures griegos', 'Yogures griegos'], Section::DAIRY_AND_EGGS];
        yield 'mercadona bread' => ['mercadona', ['Panadería y pastelería', 'Pan de horno', 'Barra de pan'], Section::BAKERY];
        yield 'mercadona flour' => ['mercadona', ['Panadería y pastelería', 'Harina y preparado repostería', 'Harina'], Section::PANTRY];
        yield 'mercadona candles' => ['mercadona', ['Panadería y pastelería', 'Velas y decoración', 'Velas'], Section::HOUSEHOLD];
        yield 'mercadona prepared dish' => ['mercadona', ['Pizzas y platos preparados', 'Pizzas', 'Pizzas refrigeradas'], Section::PANTRY];
        yield 'mercadona frozen pizza' => ['mercadona', ['Congelados', 'Pizzas', 'Pizzas'], Section::FROZEN];
        yield 'mercadona nougat' => ['mercadona', ['Azúcar, caramelos y chocolate', 'Turrones', 'Turrones'], Section::PANTRY];
        yield 'mercadona shampoo' => ['mercadona', ['Cuidado del cabello', 'Champú', 'Champú'], Section::PERSONAL_CARE];
        yield 'mercadona perfume' => ['mercadona', ['Cuidado facial y corporal', 'Perfume y colonia', 'Perfume y colonia mujer'], Section::PERSONAL_CARE];
        yield 'mercadona make-up' => ['mercadona', ['Maquillaje', 'Labios', 'Pintalabios mate'], Section::PERSONAL_CARE];
        yield 'mercadona pharmacy' => ['mercadona', ['Fitoterapia y parafarmacia', 'Parafarmacia', 'Botiquín'], Section::PERSONAL_CARE];
        yield 'mercadona baby' => ['mercadona', ['Bebé', 'Toallitas y pañales', 'Toallitas'], Section::BABY];
        yield 'mercadona pets' => ['mercadona', ['Mascotas', 'Perro', 'Alimentación seca'], Section::PETS];

        // Aldi.
        yield 'aldi chocolate' => ['aldi', ['Chocolates y dulces', 'Chocolates'], Section::PANTRY];
        yield 'aldi snacks' => ['aldi', ['Aperitivos', 'Frutos secos y semillas'], Section::PANTRY];
        yield 'aldi breakfast' => ['aldi', ['Desayuno', 'Galletas'], Section::PANTRY];
        yield 'aldi coffee' => ['aldi', ['Café, cacao e infusiones', 'Café'], Section::PANTRY];
        yield 'aldi christmas sweets' => ['aldi', ['Dulces de Navidad', 'Turrones'], Section::PANTRY];
        yield 'aldi prepared dish' => ['aldi', ['Platos preparados y pizzas', 'Platos preparados calientes'], Section::PANTRY];
        yield 'aldi gourmet dish' => ['aldi', ['Productos gourmet', 'Platos preparados'], Section::PANTRY];
        yield 'aldi gourmet cheese' => ['aldi', ['Productos gourmet', 'Quesos gourmet'], Section::DELI_AND_CHEESE];
        yield 'aldi gourmet cured meat' => ['aldi', ['Productos gourmet', 'Embutidos gourmet'], Section::DELI_AND_CHEESE];
        yield 'aldi gourmet seafood' => ['aldi', ['Productos gourmet', 'Mariscos y pescados gourmet'], Section::MEAT_AND_FISH];
        yield 'aldi gourmet meat' => ['aldi', ['Productos gourmet', 'Carnes gourmet'], Section::MEAT_AND_FISH];
        yield 'aldi frozen' => ['aldi', ['Congelados', 'Helados y postres'], Section::FROZEN];
        yield 'aldi wine' => ['aldi', ['Bebidas alcohólicas', 'Vino tinto'], Section::DRINKS];
        yield 'aldi cold cuts' => ['aldi', ['Charcutería', 'Embutidos curados'], Section::DELI_AND_CHEESE];
        yield 'aldi cheese' => ['aldi', ['Quesos', 'Queso curado, semicurado y tierno'], Section::DELI_AND_CHEESE];
        yield 'aldi fresh meat' => ['aldi', ['Carne fresca', 'Cerdo'], Section::MEAT_AND_FISH];
        yield 'aldi fish' => ['aldi', ['Pescado', 'Mariscos'], Section::MEAT_AND_FISH];
        yield 'aldi bread' => ['aldi', ['Panadería y bollería', 'Pan de horno'], Section::BAKERY];
        yield 'aldi baby' => ['aldi', ['Bebé e infantil', 'Pañales'], Section::BABY];
        yield 'aldi pets' => ['aldi', ['Mascotas', 'Comida de perro'], Section::PETS];
        yield 'aldi toys' => ['aldi', ['Juguetes', 'Desde el 11 noviembre'], Section::OTHER];

        // Bonpreu i Esclat.
        yield 'bonpreu groceries' => ['bonpreu', ['Alimentació', 'Cafès i infusions', 'Cafè en gra'], Section::PANTRY];
        yield 'bonpreu packaged bakery' => ['bonpreu', ['Alimentació', 'Fleca i brioixeria', 'Pa de motlle'], Section::BAKERY];
        yield 'bonpreu drinks' => ['bonpreu', ['Begudes', 'Aigües', 'Aigua sense gas'], Section::DRINKS];
        yield 'bonpreu cellar' => ['bonpreu', ['Celler', 'Vins', 'Blancs'], Section::DRINKS];
        yield 'bonpreu dairy' => ['bonpreu', ['Làctics i ous', 'Llets i begudes vegetals', 'Llet sencera'], Section::DAIRY_AND_EGGS];
        yield 'bonpreu fresh fruit' => ['bonpreu', ['Frescos', 'Fruites i verdures', 'Fruita', 'Pomes'], Section::FRUIT_AND_VEGETABLES];
        yield 'bonpreu butcher' => ['bonpreu', ['Frescos', 'Carnisseria', 'Porc'], Section::MEAT_AND_FISH];
        yield 'bonpreu fishmonger' => ['bonpreu', ['Frescos', 'Peixateria', 'Fumats'], Section::MEAT_AND_FISH];
        yield 'bonpreu counter fishmonger' => ['bonpreu', ['Frescos', 'Taulells', 'Peixateria'], Section::MEAT_AND_FISH];
        yield 'bonpreu counter butcher' => ['bonpreu', ['Frescos', 'Taulells', 'Carnisseria'], Section::MEAT_AND_FISH];
        yield 'bonpreu cold cuts' => ['bonpreu', ['Frescos', 'Xarcuteria', 'Pernil', 'Pernil llescat'], Section::DELI_AND_CHEESE];
        yield 'bonpreu counter cold cuts' => ['bonpreu', ['Frescos', 'Taulells', 'Xarcuteria'], Section::DELI_AND_CHEESE];
        yield 'bonpreu cheese' => ['bonpreu', ['Frescos', 'Formatges', 'Formatge peça', 'Cabra'], Section::DELI_AND_CHEESE];
        yield 'bonpreu counter cheese' => ['bonpreu', ['Frescos', 'Taulells', 'Formatgeria'], Section::DELI_AND_CHEESE];
        yield 'bonpreu bakery' => ['bonpreu', ['Frescos', 'Fleca', 'Fleca'], Section::BAKERY];
        yield 'bonpreu counter bakery' => ['bonpreu', ['Frescos', 'Taulells', 'La nostra fleca'], Section::BAKERY];
        yield 'bonpreu prepared dish' => ['bonpreu', ['Frescos', 'Plats preparats', 'Sushi'], Section::PANTRY];
        yield 'bonpreu chilled pizza' => ['bonpreu', ['Frescos', 'Pizzes i focaccies'], Section::PANTRY];
        yield 'bonpreu treats cold cuts' => ['bonpreu', ['Frescos', 'Capricis per al paladar', 'Capricis de xarcuteria'], Section::DELI_AND_CHEESE];
        yield 'bonpreu treats cheese' => ['bonpreu', ['Frescos', 'Capricis per al paladar', 'Capricis de formatge'], Section::DELI_AND_CHEESE];
        yield 'bonpreu frozen' => ['bonpreu', ['Congelats', 'Gelats i postres', 'Cons'], Section::FROZEN];
        yield 'bonpreu cleaning' => ['bonpreu', ['Neteja de la llar', 'Paper', 'Paper higiènic'], Section::HOUSEHOLD];
        yield 'bonpreu tableware' => ['bonpreu', ['Per la llar', 'Parament de la llar', 'Per cuinar', 'Estris de cuina'], Section::HOUSEHOLD];
        yield 'bonpreu textiles' => ['bonpreu', ['Per la llar', 'Tèxtil', 'Tèxtil per la llar', 'Tovalloles'], Section::HOUSEHOLD];
        yield 'bonpreu small appliances' => ['bonpreu', ['Per la llar', 'Petit electrodomèstic', 'Cuina', 'Torradores'], Section::HOUSEHOLD];
        yield 'bonpreu air fresheners' => ['bonpreu', ['Per la llar', 'Ambientadors', 'Esprai'], Section::HOUSEHOLD];
        yield 'bonpreu insecticides' => ['bonpreu', ['Per la llar', 'Insecticides', 'Trampes'], Section::HOUSEHOLD];
        yield 'bonpreu candles' => ['bonpreu', ['Per la llar', 'Espelmes', 'Altres espelmes'], Section::HOUSEHOLD];
        yield 'bonpreu fire lighting' => ['bonpreu', ['Per la llar', 'Pel foc', 'Per encendre'], Section::HOUSEHOLD];
        yield 'bonpreu household top category' => ['bonpreu', ['Per la llar'], Section::OTHER];
        yield 'bonpreu books' => ['bonpreu', ['Per la llar', 'Llibres', 'Llibres en català', 'Llibres infantils'], Section::OTHER];
        yield 'bonpreu toys' => ['bonpreu', ['Per la llar', 'Jocs i joguines', 'Vehicles'], Section::OTHER];
        yield 'bonpreu stationery' => ['bonpreu', ['Per la llar', 'Papereria i llibreria', 'Escriptura', 'Bolígrafs'], Section::OTHER];
        yield 'bonpreu DIY' => ['bonpreu', ['Per la llar', 'Bricolatge i automòbil', 'Bricolatge', 'Pintura'], Section::OTHER];
        yield 'bonpreu garden' => ['bonpreu', ['Per la llar', 'Aire lliure', 'Jardí', 'Per regar'], Section::OTHER];
        yield 'bonpreu personal care' => ['bonpreu', ['Cura personal', 'Cosmètica facial', 'Maquillatge', 'Llavis'], Section::PERSONAL_CARE];
        yield 'bonpreu pharmacy' => ['bonpreu', ['Parafarmàcia', 'Farmacioles', 'Tiretes'], Section::PERSONAL_CARE];
        yield 'bonpreu childcare in pharmacy' => ['bonpreu', ['Parafarmàcia', 'Puericultura', 'Xumets'], Section::BABY];
        yield 'bonpreu baby' => ['bonpreu', ['Nadons', 'Bolquers', 'Nadons', 'Talla mitjana (4-10 kg)'], Section::BABY];
        yield 'bonpreu pets' => ['bonpreu', ['Espai mascotes', 'Alimentació gossos', 'Gossos adults', 'Sec'], Section::PETS];
        yield 'bonpreu christmas nougat' => ['bonpreu', ['Nadal', 'Torrons', 'Xocolata'], Section::PANTRY];
        yield 'bonpreu christmas sweets' => ['bonpreu', ['Nadal', 'Mantegades i panettones'], Section::PANTRY];
        yield 'bonpreu christmas cold cuts' => ['bonpreu', ['Nadal', 'Especialitats', 'Especialitats xarcuteria'], Section::DELI_AND_CHEESE];
        yield 'bonpreu christmas toys' => ['bonpreu', ['Nadal', 'Jocs i joguines', 'Vehicles'], Section::OTHER];
        yield 'bonpreu christmas decoration' => ['bonpreu', ['Nadal', 'Decoració nadalenca'], Section::OTHER];
        yield 'bonpreu diets' => ['bonpreu', ['Dietes, intoleràncies i estils de vida', 'Nutrició esportiva', 'Gels'], Section::PANTRY];
        yield 'bonpreu organic cleaning' => ['bonpreu', ['Dietes, intoleràncies i estils de vida', 'Ecològics', 'Neteja i llar'], Section::HOUSEHOLD];
        yield 'bonpreu organic drinks' => ['bonpreu', ['Dietes, intoleràncies i estils de vida', 'Ecològics', 'Begudes'], Section::DRINKS];
        yield 'bonpreu sports drinks' => ['bonpreu', ['Dietes, intoleràncies i estils de vida', 'Nutrició esportiva', 'Begudes'], Section::DRINKS];
        yield 'bonpreu lactose free dairy' => ['bonpreu', ['Dietes, intoleràncies i estils de vida', 'Per a necessitats alimentàries específiques', 'Sense lactosa', 'Formatges i iogurts sense lactosa'], Section::DAIRY_AND_EGGS];
        yield 'bonpreu offers' => ['bonpreu', ['Ofertes', 'Preu rebaixat'], Section::OTHER];
        yield 'bonpreu new products' => ['bonpreu', ['Novetats'], Section::OTHER];
        yield 'bonpreu local products' => ['bonpreu', ['Productes Km0'], Section::OTHER];
        yield 'bonpreu charity' => ['bonpreu', ['Acció solidària'], Section::OTHER];
    }

    /**
     * @param list<string> $path
     */
    private function sectionOf(string $supermarket, array $path): Section
    {
        return new SectionMapping()->sectionOf(SupermarketId::fromString($supermarket), CategoryPath::fromSegments($path));
    }
}
