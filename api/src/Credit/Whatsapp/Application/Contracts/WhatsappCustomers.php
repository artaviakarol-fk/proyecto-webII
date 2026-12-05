<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\Contracts;

use Src\Credit\Whatsapp\Application\DTOs\FiadoMovement;
use Src\Credit\Whatsapp\Application\DTOs\WhatsappCustomer;

interface WhatsappCustomers
{
    /** The active customer registered with this number, or null when there is none or more than one. */
    public function findByPhone(string $phone): ?WhatsappCustomer;

    /** A customer of the negocio by id. */
    public function find(string $customerId): ?WhatsappCustomer;

    /** The last movement of fiado of the customer. */
    public function lastMovement(string $customerId): ?FiadoMovement;
}
