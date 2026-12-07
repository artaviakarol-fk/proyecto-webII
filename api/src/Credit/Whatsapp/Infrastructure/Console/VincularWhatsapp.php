<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Kstmostofa\LaravelWhatsApp\Exceptions\SidecarException;
use Kstmostofa\LaravelWhatsApp\Facades\WhatsApp;

/** Links the number of the negocio with WhatsApp: it saves the QR code as an image to scan from the phone. */
final class VincularWhatsapp extends Command
{
    protected $signature = 'whatsapp:vincular {--espera=180 : Segundos que se espera a que se escanee el código}';

    protected $description = 'Vincula el número de WhatsApp del negocio: guarda el código QR como imagen para escanearlo con el celular.';

    /** Show the QR code until the phone scans it. */
    public function handle(): int
    {
        $name = config('services.whatsapp.session');
        $session = WhatsApp::web(is_string($name) && $name !== '' ? $name : 'main');
        $path = storage_path('app/whatsapp/qr.png');
        $last = null;
        $deadline = time() + (int) $this->option('espera');

        try {
            $session->start();

            while (time() < $deadline) {
                $state = $session->qr();

                if (in_array($state['status'], ['authenticated', 'ready'], true)) {
                    $this->info('Número vinculado. Ya puede usarse.');

                    return self::SUCCESS;
                }

                $image = $state['qr'] ?? null;

                if (is_string($image) && $image !== $last && str_contains($image, ',')) {
                    File::ensureDirectoryExists(dirname($path));
                    File::put($path, (string) base64_decode(explode(',', $image, 2)[1], true));
                    $last = $image;
                    $this->line("Código QR guardado en: {$path}");
                    $this->line('Ábralo y escanéelo en el celular: WhatsApp > Dispositivos vinculados > Vincular un dispositivo.');
                }

                sleep(2);
            }
        } catch (SidecarException $exception) {
            $this->error('No se pudo hablar con el servicio de WhatsApp: '.$exception->getMessage());
            $this->line('¿Está corriendo? php artisan whatsapp:sidecar:start');

            return self::FAILURE;
        }

        $this->error('Se acabó el tiempo sin escanear el código. Vuelva a correr el comando.');

        return self::FAILURE;
    }
}
