<?php
namespace App\Console\Commands;
use App\Attendance\DemoProvisioner;
use Illuminate\Console\Command;
use RuntimeException;

final class ProvisionAttendanceDemo extends Command
{
    protected $signature='attendance:demo {--manifest= : Private, explicit destination manifest} {--renew-invitation : Replace only the unconsumed fictional invitation}';
    protected $description='Create the guarded fictional Horizonte scenario; never production.';
    public function handle(): int
    {
        $path=$this->option('manifest');
        if (!$path || !is_file($path) || is_link($path) || realpath($path)!==$path) throw new RuntimeException('Manifiesto privado requerido con ruta absoluta canónica.');
        if (str_starts_with(str_replace('\\','/',realpath($path)),str_replace('\\','/',public_path()).'/')
            || (PHP_OS_FAMILY !== 'Windows' && (fileperms($path) & 0077)!==0)) throw new RuntimeException('El manifiesto no debe ser público ni compartido.');
        $m=json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR);
        $result=$this->option('renew-invitation') ? app(DemoProvisioner::class)->renewInvitation($m) : app(DemoProvisioner::class)->provision($m);
        $out=dirname($path).'/scenario.json';
        if (!$result['existing'] || $this->option('renew-invitation')) {
            $tmp=$out.'.tmp';
            $f=fopen($tmp,'x');fwrite($f,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));fclose($f);
            chmod($tmp,0600);rename($tmp,$out);
        }
        $this->info($result['existing']?'Escenario existente conservado.':'Escenario ficticio creado.');
        $this->line('Consulta privada: '.$out);
        return self::SUCCESS;
    }
}
