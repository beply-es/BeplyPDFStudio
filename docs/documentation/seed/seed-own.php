<?php
chdir('/var/www/html');require 'vendor/autoload.php';define('FS_FOLDER',getcwd());require 'config.php';date_default_timezone_set('Europe/Madrid');\FacturaScripts\Core\Kernel::init();
use FacturaScripts\Dinamic\Model\Empresa;
$found=false;foreach(Empresa::all([],[],0,0) as $e){if($e->nombre==='Levante Servicios, SL')$found=true;}
if(!$found){$e=new Empresa();$base=new Empresa();if(!$base->load(1))throw new Exception('Empresa base no encontrada');$data=$base->toArray();unset($data['idempresa']);$data['nombre']='Levante Servicios, SL';$data['nombrecorto']='Levante Servicios';$data['cifnif']='B46773107';$data['email']='administracion@levante-servicios.es';$e->loadFromData($data);if(!$e->save())throw new Exception('Segunda empresa no guardada');}
$st=new \FacturaScripts\Dinamic\Model\BeplyPdfStyle();if($st->load(1)){$st->nombre='Resumen general';if(!$st->save())throw new Exception('Nombre público del estilo no guardado');}
$out=[];foreach(Empresa::all([],[],0,0) as $e){$out[]=['id'=>$e->idempresa,'name'=>$e->nombre];}echo json_encode(['status'=>'seeded','companies'=>$out],JSON_UNESCAPED_UNICODE).PHP_EOL;
