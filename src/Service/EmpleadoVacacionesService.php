<?php
declare(strict_types=1);

namespace Perfushopping\Web\Service;

use Perfushopping\Web\Repo\EmpleadoRepo;

final class EmpleadoVacacionesService
{
    /** @param string[] $feriados */
    public function derechoAnual(array $empleado, int $periodo, array $feriados): array
    {
        $fechaIngreso = trim((string)($empleado['fecha_ingreso'] ?? ''));
        if (!$this->fechaValida($fechaIngreso)) {
            return ['dias' => null, 'estado' => 'pendiente_ingreso', 'antiguedad' => null, 'dias_trabajados' => null];
        }
        $ingreso = new \DateTimeImmutable($fechaIngreso);
        $cierre = new \DateTimeImmutable($periodo . '-12-31');
        if ($ingreso > $cierre) {
            return ['dias' => null, 'estado' => 'ingreso_futuro', 'antiguedad' => 0, 'dias_trabajados' => 0];
        }

        $antiguedad = (int)$ingreso->diff($cierre)->y;
        $diasPorAntiguedad = match (true) {
            $antiguedad <= 5 => 14,
            $antiguedad <= 10 => 21,
            $antiguedad <= 20 => 28,
            default => 35,
        };
        $inicioAnio = new \DateTimeImmutable($periodo . '-01-01');
        if ($ingreso < $inicioAnio) {
            $diasTrabajados = (new EmpleadoRepo())->diasTrabajadosPeriodo(
                (int)($empleado['admin_user_id'] ?? 0),
                $inicioAnio->format('Y-m-d'),
                $cierre->format('Y-m-d')
            );
            if ($diasTrabajados > 0 && $diasTrabajados <= ($this->diasLaborablesAnio($periodo, $feriados) / 2)) {
                return [
                    'dias' => intdiv($diasTrabajados, 20),
                    'estado' => 'proporcional_revisar',
                    'antiguedad' => $antiguedad,
                    'dias_trabajados' => $diasTrabajados,
                ];
            }
            return [
                'dias' => $diasPorAntiguedad,
                'estado' => $diasTrabajados > 0 ? 'calculado_asistencia' : 'calculado_antiguedad',
                'antiguedad' => $antiguedad,
                'dias_trabajados' => $diasTrabajados > 0 ? $diasTrabajados : null,
            ];
        }

        $diasTrabajados = (new EmpleadoRepo())->diasTrabajadosPeriodo(
            (int)($empleado['admin_user_id'] ?? 0),
            $fechaIngreso,
            $cierre->format('Y-m-d')
        );
        if ($diasTrabajados <= 0) {
            return ['dias' => null, 'estado' => 'revisar_asistencia', 'antiguedad' => $antiguedad, 'dias_trabajados' => 0];
        }

        $diasLaborablesAnio = $this->diasLaborablesAnio($periodo, $feriados);
        if ($diasTrabajados > ($diasLaborablesAnio / 2)) {
            return [
                'dias' => $diasPorAntiguedad,
                'estado' => 'calculado_asistencia',
                'antiguedad' => $antiguedad,
                'dias_trabajados' => $diasTrabajados,
            ];
        }

        return [
            'dias' => intdiv($diasTrabajados, 20),
            'estado' => 'proporcional_revisar',
            'antiguedad' => $antiguedad,
            'dias_trabajados' => $diasTrabajados,
        ];
    }

    public function sector(array $empleado): string
    {
        $role = strtolower(trim((string)($empleado['rol'] ?? '')));
        return match ($role) {
            'ventas' => 'Ventas',
            'compras' => 'Compras',
            'caja' => 'Caja',
            'administracion', 'superadmin' => 'Administración',
            default => $role !== '' ? ucfirst($role) : 'Sin sector',
        };
    }

    /** @param string[] $feriados */
    public function fechaReintegro(string $fechaFin, array $feriados, string $diasDescanso = ''): string
    {
        $feriadoSet = array_fill_keys($feriados, true);
        $descanso = $this->diasDescanso($diasDescanso);
        $date = (new \DateTimeImmutable($fechaFin))->modify('+1 day');
        while (isset($feriadoSet[$date->format('Y-m-d')]) || ($descanso && in_array((int)$date->format('N'), $descanso, true))
            || (!$descanso && (int)$date->format('N') === 7)) {
            $date = $date->modify('+1 day');
        }
        return $date->format('Y-m-d');
    }

    /** @param string[] $feriados */
    public function esDiaLaboral(string $fecha, array $feriados, string $diasDescanso = ''): bool
    {
        if (!$this->fechaValida($fecha) || in_array($fecha, $feriados, true)) return false;
        $weekday = (int)(new \DateTimeImmutable($fecha))->format('N');
        $descanso = $this->diasDescanso($diasDescanso);
        return $descanso ? !in_array($weekday, $descanso, true) : $weekday !== 7;
    }

    /** Returns null when weekly rest days have not been configured. */
    public function inicioCompatibleConDescanso(string $fechaInicio, string $diasDescanso, array $feriados): ?bool
    {
        $descanso = $this->diasDescanso($diasDescanso);
        if (!$descanso) return null;
        $date = new \DateTimeImmutable($fechaInicio);
        if (in_array((int)$date->format('N'), $descanso, true)) return false;
        $anterior = $date->modify('-1 day');
        return in_array((int)$anterior->format('N'), $descanso, true) || in_array($anterior->format('Y-m-d'), $feriados, true);
    }

    public function horaDesdeHorario(string $horario): ?string
    {
        if (preg_match('/\b([01]\d|2[0-3]):[0-5]\d\b/', $horario, $matches)) return $matches[0];
        return null;
    }

    /** @param string[] $feriados */
    private function diasLaborablesAnio(int $year, array $feriados): int
    {
        $feriadoSet = array_fill_keys($feriados, true);
        $date = new \DateTimeImmutable($year . '-01-01');
        $end = new \DateTimeImmutable($year . '-12-31');
        $count = 0;
        for (; $date <= $end; $date = $date->modify('+1 day')) {
            if ((int)$date->format('N') <= 6 && !isset($feriadoSet[$date->format('Y-m-d')])) $count++;
        }
        return $count;
    }

    private function fechaValida(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return false;
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    /** @return int[] ISO weekday numbers (Monday=1, Sunday=7). */
    private function diasDescanso(string $value): array
    {
        $map = ['lunes'=>1, 'martes'=>2, 'miercoles'=>3, 'miércoles'=>3, 'jueves'=>4, 'viernes'=>5, 'sabado'=>6, 'sábado'=>6, 'domingo'=>7];
        $out = [];
        foreach (preg_split('/[^a-zA-ZáéíóúÁÉÍÓÚñÑ]+/u', mb_strtolower($value, 'UTF-8')) ?: [] as $part) {
            if (isset($map[$part])) $out[$map[$part]] = $map[$part];
        }
        sort($out);
        return array_values($out);
    }
}
