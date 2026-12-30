<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    protected $connection = 'club_comofra';

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'cuil',
        'direccion',
        'telefono',
        'company_id',
        'pais_id',
        'provincia_id',
        'localidad_id',
        'imagen',
        'fecha_nacimiento',
        'activo',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'fecha_nacimiento' => 'date',
        'activo' => 'boolean',
        'password' => 'hashed',
    ];

    protected string $guard_name = 'web';

    public function administraAvancesGlobales(): bool
    {
        // Administra quien tiene rol de administrador en Club Comofra o el sector Administrador activo.
        return $this->activo && ($this->hasAnyRole(['admin_sitio', 'admin_empresa']) || in_array('administrador', $this->areas(), true));
    }

    /**
     * Áreas de la app según los sectores activos del usuario en Club Comofra.
     * El sector Administrador ve todo (incluido ABM). Sin sector: solo "operacion".
     */
    public const AREAS_POR_SECTOR = [
        'administrador' => ['adm', 'administrador', 'administracion'],
        'produccion' => ['prod', 'produccion'],
        'calidad' => ['cal', 'calidad'],
        'mantenimiento' => ['mant', 'mantenimiento'],
        'ventas' => ['ven', 'vta', 'venta', 'ventas'],
    ];

    private ?array $areasCache = null;

    public function areas(): array
    {
        if ($this->areasCache !== null) {
            return $this->areasCache;
        }
        $areas = ['operacion'];
        if ($this->activo) {
            foreach ($this->sectors as $sector) {
                if (!$sector->active || !$sector->pivot->active || $sector->company_id != $this->company_id) {
                    continue;
                }
                $ids = [\Illuminate\Support\Str::slug((string) $sector->code, '_'), \Illuminate\Support\Str::slug((string) $sector->name, '_')];
                foreach (self::AREAS_POR_SECTOR as $area => $alias) {
                    if (array_intersect($ids, $alias)) {
                        $areas[] = $area;
                    }
                }
            }
        }
        if (in_array('administrador', $areas, true)) {
            $areas = ['operacion', ...array_keys(self::AREAS_POR_SECTOR)];
        }
        return $this->areasCache = array_values(array_unique($areas));
    }

    /** $area admite varias separadas por "|": alcanza con tener una. */
    public function puedeVerArea(string $area): bool
    {
        return (bool) array_intersect(explode('|', $area), $this->areas());
    }

    /** Para el menú: si puede entrar a la ruta según la tabla de acceso de routes/web.php. */
    public function puedeVerRuta(string $nombre): bool
    {
        $ruta = \Illuminate\Support\Facades\Route::getRoutes()->getByName($nombre);
        if (!$ruta) {
            return false;
        }
        foreach ($ruta->middleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'area:') && !$this->puedeVerArea(substr($m, 5))) {
                return false;
            }
        }
        return true;
    }

    /** Pantalla de inicio según el sector. */
    public function rutaInicio(): string
    {
        return match (true) {
            $this->puedeVerArea('produccion') => 'dashboard',
            $this->puedeVerArea('mantenimiento') => 'mantenimiento.mis-tareas',
            $this->puedeVerArea('calidad') => 'calidad.index',
            $this->puedeVerArea('ventas') => 'ventas.index',
            default => 'hallazgos.index',
        };
    }

    public function puedeOperarEtapaGlobal(EtapaProduccion $etapa): bool
    {
        if ($this->administraAvancesGlobales()) {
            return true;
        }

        if (!$this->activo || !$this->hasRole('empleado')
            || !in_array($etapa->codigo, \App\Services\SectoresProduccion::CODIGOS, true)) {
            return false;
        }

        $normalizar = fn ($valor) => \Illuminate\Support\Str::slug((string) $valor, '_');
        $codigo = $normalizar($etapa->codigo);
        $equivalencias = [
            'plegado' => ['pleg'],
            'mezanizado' => ['mecanizado'],
            'linea_montaje' => ['linea_de_montaje'],
        ];

        return $this->sectors->contains(function (Sector $sector) use ($normalizar, $codigo, $equivalencias) {
            if (!$sector->active || !$sector->pivot->active || $sector->company_id != $this->company_id) {
                return false;
            }

            $identificadores = [$codigo, ...($equivalencias[$codigo] ?? [])];

            return in_array($normalizar($sector->code), $identificadores, true)
                || in_array($normalizar($sector->name), $identificadores, true);
        });
    }

    public function sectors(): BelongsToMany
    {
        return $this->belongsToMany(
            Sector::class,
            'sector_user',
            'user_id',
            'sector_id'
        )->withPivot([
            'principal',
            'active',
        ])->withTimestamps();
    }
}
