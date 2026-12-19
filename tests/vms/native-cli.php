<?php
require __DIR__.'/../../app/Services/Vms/NativeEngine.php';
try { $d=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);echo json_encode((new \App\Services\Vms\NativeEngine())->calculate($d['calculator'],$d['input']),JSON_THROW_ON_ERROR); } catch(Throwable $e){fwrite(STDERR,$e->getMessage());exit(1);}
