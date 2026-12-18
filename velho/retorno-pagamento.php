<?php
// Retorno do checkout não aprova pagamento. O usuário retorna à área autenticada para consultar.
declare(strict_types=1);
header('Cache-Control: no-store');
header('Location: ./#/assinatura?retorno=mercadopago',true,303);
exit;
