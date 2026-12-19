<?php
return ['algorithms'=>json_decode(file_get_contents(__DIR__.'/vms_algorithms.json'),true,512,JSON_THROW_ON_ERROR),'engine_version'=>'1.6.2','max_people_per_plan'=>(int)env('VMS_MAX_PEOPLE_PER_PLAN',100),'max_repeats_per_person'=>(int)env('VMS_MAX_REPEATS_PER_PERSON',1000),'max_measurements_per_plan'=>(int)env('VMS_MAX_MEASUREMENTS_PER_PLAN',20000)];
