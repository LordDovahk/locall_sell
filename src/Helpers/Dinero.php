<?php
declare(strict_types=1);

/**
 * Dinero en CENTAVOS ENTEROS. Nunca se usa float para calcular importes:
 * evita errores de redondeo (p. ej. 0.1 + 0.2). Solo valores no negativos.
 */
final class Dinero
{
    /** "45.90" | "45.9" | "45" -> 4590 */
    public static function aCentavos(string $decimal): int
    {
        if (preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/', trim($decimal), $m) !== 1) {
            throw new InvalidArgumentException('Monto no valido');
        }
        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** 4590 -> "45.90" */
    public static function aDecimal(int $centavos): string
    {
        return intdiv($centavos, 100) . '.' . str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Para mostrar en pantalla: 123456 -> "$1,234.56" */
    public static function mostrar(int $centavos): string
    {
        return '$' . number_format(intdiv($centavos, 100)) . '.' . str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }
}
