<?php
/**
 * Default values of settings.
 *
 * @license GPL 2 http://www.gnu.org/licenses/gpl-2.0.html
 * @author Jens Brokfeld <geofreak.de@gmail.com>
 */

$conf['enabled'] = 1;
$conf['date'] = 1;
$conf['time'] = 1;
$conf['ip']  = 1;
$conf['user'] = 1;
$conf['host_name'] = 0; // reverse DNS lookup on every request is slow and can be abused for DoS
$conf['query_string'] = 1;
$conf['user_agent'] = 1;
$conf['ns_exclude'] = '';
$conf['monthly'] = 0;
