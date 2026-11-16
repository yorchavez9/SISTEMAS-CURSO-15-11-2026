<?php

namespace App\Domain\Billing\Enums;

/**
 * Motivos de traslado (catálogo 20 SUNAT) de la guía de remisión remitente.
 */
enum TransferReason: string
{
    case Sale = '01';
    case Purchase = '02';
    case SaleThirdParty = '03';
    case BetweenEstablishments = '04';
    case Consignment = '05';
    case Return = '06';
    case PickupTransformed = '07';
    case Import = '08';
    case Export = '09';
    case Other = '13';
    case SaleToConfirm = '14';
    case ForTransformation = '17';
    case ItinerantIssuer = '18';
    case PrimaryZone = '19';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Venta',
            self::Purchase => 'Compra',
            self::SaleThirdParty => 'Venta con entrega a terceros',
            self::BetweenEstablishments => 'Traslado entre establecimientos de la misma empresa',
            self::Consignment => 'Consignación',
            self::Return => 'Devolución',
            self::PickupTransformed => 'Recojo de bienes transformados',
            self::Import => 'Importación',
            self::Export => 'Exportación',
            self::Other => 'Otros',
            self::SaleToConfirm => 'Venta sujeta a confirmación del comprador',
            self::ForTransformation => 'Traslado de bienes para transformación',
            self::ItinerantIssuer => 'Traslado emisor itinerante de comprobantes de pago',
            self::PrimaryZone => 'Traslado a zona primaria',
        };
    }

    /**
     * Claves numéricas («13»…) quedan como enteros en PHP: los consumidores
     * las convierten a texto.
     *
     * @return array<int|string, string>
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $case) {
            $labels[$case->value] = $case->value.' · '.$case->label();
        }

        return $labels;
    }
}
