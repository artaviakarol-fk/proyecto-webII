<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Src\Inventory\Products\Infrastructure\Persistence\Models\ProductModel;
use Src\Shared\Domain\ImageFolders;
use Src\Shared\Domain\ValueObjects\NegocioId;
use Src\Shared\Infrastructure\Storage\DiskImageStorage;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;

final class ProductosDemoSeeder extends Seeder
{
    /**
     * Fictitious products: code, name, category, sale price, cost, stock, perishable, liquor and units sold per day.
     *
     * The stocks are on purpose uneven, so the restock report has something to say: some products are out of stock,
     * some are about to run out and some are fine. The pace is what VentasDemoSeeder sells of each one; the stock is not
     * taken from those sales.
     *
     * @var list<array{string, string, string, string, string, int, bool, bool, float}>
     */
    public const array PRODUCTS = [
        ['7441001100011', 'Arroz Tío Pelón 1.8 kg', 'Abarrotes', '1350.00', '1050.00', 40, false, false, 2.5],
        ['7441001100028', 'Frijoles negros Tío Pelón 800 g', 'Abarrotes', '1600.00', '1250.00', 25, false, false, 1.8],
        ['7441001100035', 'Leche semidescremada Dos Pinos 1 L', 'Lácteos', '950.00', '760.00', 30, true, false, 6.0],
        ['7441001100042', 'Pan cuadrado Bimbo', 'Panadería', '1450.00', '1100.00', 12, true, false, 5.0],
        ['7441001100059', 'Cerveza Imperial Silver 350 ml', 'Licores', '900.00', '650.00', 48, false, true, 4.0],
        ['7441001100060', 'Azúcar 1 kg', 'Abarrotes', '1100.00', '850.00', 35, false, false, 3.0],
        ['7441001100061', 'Aceite vegetal Clover 900 ml', 'Abarrotes', '2650.00', '2100.00', 6, false, false, 1.5],
        ['7441001100062', 'Sal Sol 500 g', 'Abarrotes', '600.00', '420.00', 50, false, false, 0.5],
        ['7441001100063', 'Atún en lata Splash 230 g', 'Abarrotes', '1350.00', '1000.00', 0, false, false, 2.0],
        ['7441001100064', 'Pasta espagueti Roma 400 g', 'Abarrotes', '1050.00', '780.00', 22, false, false, 1.5],
        ['7441001100065', 'Café molido 1820 500 g', 'Abarrotes', '2850.00', '2200.00', 3, false, false, 1.2],
        ['7441001100066', 'Harina de trigo Great Value 1 kg', 'Abarrotes', '1300.00', '1000.00', 18, false, false, 0.7],
        ['7441001100067', "Salsa de tomate Natura's 430 g", 'Abarrotes', '1200.00', '900.00', 14, false, false, 0.8],
        ['7441001100068', 'Queso blanco Turrialba 500 g', 'Lácteos', '3200.00', '2500.00', 8, true, false, 1.4],
        ['7441001100069', 'Huevos cartón de 30', 'Lácteos', '5200.00', '4300.00', 4, true, false, 1.6],
        ['7441001100070', 'Margarina Numar 500 g', 'Lácteos', '1900.00', '1500.00', 16, true, false, 0.6],
        ['7441001100071', 'Yogur de frutas Coronado 1 L', 'Lácteos', '1750.00', '1350.00', 0, true, false, 0.0],
        ['7441001100072', 'Pan de molde integral Bimbo 480 g', 'Panadería', '1650.00', '1250.00', 10, true, false, 1.0],
        ['7441001100073', 'Gaseosa cola Zero 600 ml', 'Bebidas', '1700.00', '1300.00', 24, false, false, 3.5],
        ['7441001100074', 'Agua Alma 600 ml', 'Bebidas', '700.00', '450.00', 60, false, false, 5.0],
        ['7441001100075', 'Jugo de naranja Dos Pinos 500 ml', 'Bebidas', '1500.00', '1100.00', 20, true, false, 1.2],
        ['7441001100076', 'Detergente en polvo Fort3 2.5 kg', 'Limpieza', '2900.00', '2300.00', 15, false, false, 0.8],
        ['7441001100077', 'Jabón en barra Zote 100 g', 'Limpieza', '650.00', '450.00', 30, false, false, 1.0],
        ['7441001100078', 'Papel higiénico Nevax 4 rollos', 'Limpieza', '2400.00', '1850.00', 7, false, false, 1.7],
        ['7441001100079', 'Cloro Clorox Blanko 450 ml', 'Limpieza', '1250.00', '900.00', 12, false, false, 0.6],
        ['7441001100080', "Papas fritas Ziba's 26 g", 'Snacks', '1100.00', '800.00', 28, false, false, 2.2],
        ['7441001100081', 'Galletas de soda Costa 240 g', 'Snacks', '1150.00', '850.00', 5, false, false, 1.8],
        ['7441001100082', 'Chocolate en barra Gallito 100 g', 'Snacks', '900.00', '650.00', 40, false, false, 1.5],
        ['7441001100083', 'Cerveza Pilsen lata 473 ml', 'Licores', '1100.00', '800.00', 36, false, true, 2.5],
        ['7441001100084', 'Ron Centenario 700 ml', 'Licores', '8900.00', '7000.00', 6, false, true, 0.3],
    ];

    /** Seed the same catalog in each demo negocio, each one under its own row-level security scope. */
    public function run(NegocioTransaction $transaction): void
    {
        foreach ([NegociosDemoSeeder::TERESITA_ID, NegociosDemoSeeder::LA_ESQUINA_ID] as $negocioId) {
            $transaction->run($negocioId, function () use ($negocioId): void {
                foreach (self::PRODUCTS as [$code, $name, $category, $price, $cost, $stock, $perishable, $liquor]) {
                    $product = ProductModel::query()->updateOrCreate(
                        ['negocio_id' => $negocioId, 'codigo' => $code],
                        [
                            'nombre' => $name,
                            'categoria' => $category,
                            'precio_venta' => $price,
                            'costo_actual' => $cost,
                            'stock' => $stock,
                            'es_perecedero' => $perishable,
                            'es_licor' => $liquor,
                        ],
                    );

                    $this->attachPhoto($product, $negocioId, $code);
                }
            });
        }
    }

    /** Hashes of the demo images that lighter ones replaced (the first drawings and the heavy PNG photos): a product that still has one gets the new photo. */
    private const array OLD_DRAWINGS = [
        '884744ed94117cea2d86f524531e98c6e098de65c4a56fa85d8332ca5922437a',
        '5bd47d928bca317872c0b6f84e1d271bc6fedeaa87894fae4934f875b8a85111',
        'b2e3ab2e2f15f946376cc5849e11100bbcca1fb1c60cd7b56718b83607578207',
        'e34129138825e85ecb4e5a3b43e20280e8271343e5e948596e8067fac789986c',
        '1bf11c13122b6f3f7179a5c344b150a090920131ec9bbe77d507fbb841b728f2',
        '84023a7ec4155eab72cc7d43a62b5d1d7465bfd9a5d9db97ab29f387ea7dc7ca',
        'ebc385e7b518cea9209ef4869cf893738da3039d301ac9664e6c90b4f693eccb',
        'e38b6c16726e77a1889f354d2db0fa8780b5e51a756e6630113378bc6b040661',
        '3dafbb6ed37b072670c5c0752b5b250464693e4bbb8eb29c6c980a0e681a9ec2',
        '500dee8bf4c27239042cf06a3de3afcd9d34c1e32a56e97115ddcf0c5280058f',
        'd2d81da12fac3ca660ec94120d4393761a2b5357e4c680079f3f835a4aad6374',
        '3d67a72f9edad7245410d6bc7673167cadb68189e6266ff73f8d6f6723218a26',
        '054d3d04e295e7a09c60a568fed00cbab98238e64e5e09e87d61c33548cee699',
        '40897dd8e51fc2ad0b55515960ff14fd7b2f5cfa6af59a16d96183f9c62fdc3c',
        'bb9b0be918dab70e05f90921a910362ce523b4311a2d1a84c7e3c50906f12591',
        'bc9a2a2f88c93d1185e8fbf91398ec751eae007e5712d47faa21b9451754b6f0',
        'def2645be0adf00e805f690c874d5c456135ffee3bef75d4f4058311988ee6c4',
        '2543748e85361b077df3f4698f640cdbeec6d2ca8d59d4352a29ce47c72cc77e',
        '7c64e28904758d4ccd03e7c190290e4a8b0b728ed664337cc2560ce0f66f2cdc',
        '73cdde3b7b05261c99588ce58d5868f70bce8bda1b224ff01a91b89838018f20',
        'f92a75eef006f668c090ad0eb587444d289f0d012ae20703e56c4668c5c92a5b',
        '7dc09a618241899f57a4e3e9333f3797d8655e17d37e797df0257579528970b3',
        'a6741c3cea7cc732d2d04e8bbed45a78a6db96964804bada462e8655a754fdbb',
        '0712628ba2cfd2dfa3f0985a6f5ad30ec933390726a526e7489110a7c7004bf8',
        'a33f14983f811e15173f5662b7e8fbf55ed3d030bde52da736088654b65172e6',
        '656c36a237c9b418e525e9a7a8577315bde022b793c994bec9c61b2b334c527d',
        '664b6db21e6ad19622077fe2d19c00905c47e2f059946b8ef43452a3fe8fc2ff',
        '1309e1658c5864d2406db96f11a4eec0df37c385ac7c6e266f738c8903afd481',
        'c1181f0a6e8744bd1c9f75d27054ddd62d058c717775edd850e57b1d91457040',
        '55d0ed824b8220a57de0fe499bb1afbd0fb84a02105daffd1cff3031818faedb',
        '6cfe5394186508f9b9d43e33126d125f547c1c6c185989ad0beede84b73a219a',
        '872e8b12e2cc11fbf8adecb0f1df3dafd65e3875dc787cb30343ce9f8db492b4',
        'c0287ec5a98be6b6251422093b2be540b6a6a51fab041d8ecc8fc174849527cb',
        '84f9ddac7c41339b82aef2dff2a2c6044902246149db3a97425a114ec3338e78',
        '717e654bf729d8554bd39b2e855c9e52a4b8347f6831bd9f249c6a2472fd70b5',
        'd03499cbdc663c8b05d461811f82086b1a13baa766c58534e337d7a9e2c7c234',
        '2d7676ce31184a42c9d904a0bfd453844265faadf4f9d703d52d63e0b217fc82',
        '68ca475ed8e404771dbe9fba5842dd930ad34be2ab700c138a7433b5feb4e58e',
        'fa7a9969d1309644ce38555d3977d34ba3516f5aa51ff1cabd4ef1bea70c556a',
        '8ff956cdc43e012a5e39a8206b92fca955ebbeedfed1a62bfb350d78455e7b01',
        'f1d4a7932ce12dfff5f95863221fd10bcf40dde46846c598749e60fdf6cfc378',
        'ff9b1eb272b2ce42a811335ceda25fb784ed16c828423ea796076cb45cf73ce6',
        '52522724ef9f10aeaed64b41a59121314dff1e5a4068d9ceeb85bf1109e1ccb7',
        '2ffcda09f285230ebc5229d50c7be605d1616d748344ca5026330c5db12d47b6',
        '828a5ab73c8c288c19a736aaca99de9e96a19114a890c2f921d3d8e9b495a6f1',
        '980ef3eae86450f62793b8d997b171096f78ab85cbd86cf20f1c3fd10b44e628',
        '6ad5481f507d5050b171e865e7e7d3c3e47750e3fe6a02b8c9c50f7776925f38',
        '86a8fddfdd6a28c414d11a52f0e0dff5415bbad2957c16e9218a7203af751dd6',
        '98ef5b7352f30b123eb0ea2fe8fa3e2643d15ce26ba14269e7256376ca7a43a2',
        'd92cfb66d11146af8ac9d8a713f9dab7021fa0d6b2e62e1b2a7a226a7724bbd2',
        '3a7000a5904c3e8e7aa2868ed4fccfa1a9441625f6dbd0214c0dd9e0a237c781',
        '29496eb090bd06c36ca6665203cc2892e7d2ecd9053f3e34450bb801eca0d5f7',
        '4d77d5cdebc9ecde5091e9f829d6be2e2762a32171694fbb3c98d935530b805e',
        '9e6f65cd90fb4fb679d110d5d4701f88e8477427c27e9f6176ecdbc9c63ba848',
        'eb38618352de2d7705636a9ac443d87a8287580e5516ec0e23a7ce994704a13b',
        '9582e828c6aa4720a0e0a570cc27fe6c592f0834a41d0713d0d62c73405facc5',
        '964689089157e0f0629da570f899a5829688178e8362615c135e072d321f91d5',
        'f2c9c489ab6d89ac0a21ea2144da70e3dd461b04280b92c9905bc8128b149676',
        '4721f65c885d6ea772081f2227bd61172e02c9c6fb3ad291eac66580802ab476',
        '3c572b5278cc49596e7c6a42dadd425fcb7363361b179372699c8148a133af11',
    ];

    /**
     * Give the product the demo photo that matches its code (database/seeders/images/{code}.webp), if it has none yet
     * or still has an old drawing. A photo that someone uploaded is never replaced.
     */
    private function attachPhoto(ProductModel $product, string $negocioId, string $code): void
    {
        $source = __DIR__.'/images/'.$code.'.webp';

        $uploaded = $product->foto_path !== null
            && ! in_array(pathinfo((string) $product->foto_path, PATHINFO_FILENAME), self::OLD_DRAWINGS, true);

        if ($uploaded || ! is_file($source)) {
            return;
        }

        $storage = new DiskImageStorage;
        $old = $product->foto_path;
        $path = $storage->store(ImageFolders::product(new NegocioId($negocioId), (string) $product->id), $source, 'webp');
        $product->update(['foto_path' => $path]);

        // The image that was replaced is no longer used: it is removed so the disk does not keep heavy copies.
        if ($old !== null && $old !== $path) {
            $storage->delete((string) $old);
        }
    }
}
