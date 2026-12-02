<?php

declare(strict_types=1);

return [

    'sale_not_found' => 'La venta no existe.',
    'purchase_without_reservations' => 'No tiene reservas activas para comprar: reserve productos primero o vuelva a reservar si vencieron.',
    'sale_without_lines' => 'La venta debe tener al menos una línea.',
    'duplicate_product' => 'Un producto solo puede aparecer una vez en la venta.',
    'quantity_out_of_range' => 'La cantidad debe ser un número entero entre 1 y :max.',
    'payment_method_invalid' => 'La forma de pago de la venta no es válida.',
    'payment_reference_invalid' => 'El número de autorización o de comprobante debe tener entre 1 y 60 caracteres, y solo va con tarjeta o SINPE Móvil.',
    'sale_not_open' => 'La venta ya no está abierta, por eso no se puede modificar ni cobrar.',
    'sale_already_cancelled' => 'La venta ya está anulada.',
    'product_unavailable' => 'Uno de los productos de la venta ya no está disponible.',
    'buyer_id_required_for_liquor' => 'La venta incluye licor: registre la cédula del comprador en cedula_comprador para completarla.',
    'buyer_id_invalid' => 'La cédula del comprador debe tener entre :min y :max dígitos.',
    'expired_units_warning' => 'Hay :count unidades vencidas de :product en el estante: no se pueden vender, pero las demás sí.',
    'insufficient_stock' => 'No alcanza el stock de :product. Disponible para vender: :available.',

    'ai_unavailable' => 'El asistente de IA no está disponible en este momento. Registre la venta a mano.',
    'ai_invalid_answer' => 'El asistente de IA respondió algo que no se pudo usar. Intente de nuevo o registre la venta a mano.',
    'ai_busy' => 'El asistente de IA está atendiendo otras ventas. Intente en unos segundos o registre la venta a mano.',
    'ai_not_a_sale' => 'El texto no menciona ningún producto. Escriba qué se vende, por ejemplo: «2 leches y 1 pan».',
    'ai_text_invalid' => 'Escriba la venta en un texto de hasta :max caracteres.',

];
