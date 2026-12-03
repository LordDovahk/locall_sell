<?php
declare(strict_types=1);

/** Registro de eventos en log_eventos. Un fallo al registrar nunca rompe la peticion. */
final class Bitacora
{
    /** Quita caracteres de control (saltos de linea, etc.) para impedir lineas falsas en la bitacora. */
    private static function limpiar(?string $texto): ?string
    {
        if ($texto === null) {
            return null;
        }
        return preg_replace('/[\x00-\x1F\x7F]+/', ' ', $texto) ?? '';
    }

    public static function registrar(string $tipo, ?int $usuarioId, ?string $usuarioTxt, ?string $detalle = null): void
    {
        try {
            $st = Database::conexion()->prepare(
                'INSERT INTO log_eventos (tipo, usuario_id, usuario_txt, ip, detalle)
                 VALUES (:tipo, :uid, :utxt, :ip, :detalle)'
            );
            $st->execute([
                ':tipo'    => mb_substr((string) self::limpiar($tipo), 0, 40),
                ':uid'     => $usuarioId,
                ':utxt'    => $usuarioTxt === null ? null : mb_substr((string) self::limpiar($usuarioTxt), 0, 50),
                ':ip'      => mb_substr((string) self::limpiar(ip_cliente()), 0, 45),
                ':detalle' => $detalle === null ? null : mb_substr((string) self::limpiar($detalle), 0, 500),
            ]);
        } catch (Throwable $e) {
            error_log('[Locall Sell] No se pudo registrar evento ' . $tipo . ': ' . $e->getMessage());
        }
    }
}
