<?php

return ['allowed_hosts' => array_values(array_filter(explode(',', env('MONITOR_ALLOWED_HOSTS', '*')))), 'max_response_bytes' => 2097152];
