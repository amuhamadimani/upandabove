<?php

/* A server may have a web server in front that passes requests on (deploy/nginx-site.conf).
   Only then is its word taken for the visitor's address and for HTTPS: set TRUSTED_PROXIES=*
   there. Left unset, nothing is trusted. */

return [

    'proxies' => env('TRUSTED_PROXIES'),

];
