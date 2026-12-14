<?php

use dokuwiki\Extension\ActionPlugin;
use dokuwiki\Extension\Event;
use dokuwiki\Extension\EventHandler;
use dokuwiki\Utf8\PhpString;

/**
 * DokuWiki Plugin logger (Action Component)
 *
 * @license GPL 2 http://www.gnu.org/licenses/gpl-2.0.html
 * @author Jens Brokfeld <geofreak.de@gmail.com>
 */
class action_plugin_logger_logging extends ActionPlugin
{
    /** @var int maximum number of characters stored per log field */
    protected const MAX_FIELD_LENGTH = 1000;

    /** @var string[] query parameters whose values must never be written to the log (lowercase) */
    protected const SENSITIVE_PARAMS = ['p', 'pass', 'passchk', 'pwauth', 'sectok'];

    /**
     * Registers a callback function for a given event
     *
     * @param EventHandler $controller DokuWiki's event controller object
     * @return void
     */
    public function register(EventHandler $controller)
    {
        #Log dokuwiki page requests
        $controller->register_hook('ACTION_ACT_PREPROCESS', 'BEFORE', $this, 'handle_before', []);

        #Log dokuwiki media files requests
        $controller->register_hook('FETCH_MEDIA_STATUS', 'BEFORE', $this, 'handle_before', []);
    }

    /**
     * Logs the current request
     *
     * @param Event $event
     * @param mixed $param
     * @return void
     */
    public function handle_before(Event $event, $param)
    {
        global $ID;

        if ($event->name === 'FETCH_MEDIA_STATUS') {
            $media = (string) ($event->data['media'] ?? '');
            $id = media_isexternal($media) ? '' : cleanID($media);
        } else {
            $id = cleanID((string) $ID);
        }

        if ($this->isExcluded($id)) return;

        $this->_log();
    }

    /**
     * Checks if the given page or media id lies in one of the excluded namespaces
     *
     * Namespaces are configured as a semicolon separated list, e.g. "private;wiki:intern"
     *
     * @param string $id cleaned page or media id
     * @return bool
     */
    protected function isExcluded($id)
    {
        if ($id === '') return false;

        foreach (explode(';', (string) $this->getConf('ns_exclude')) as $ns) {
            $ns = cleanID($ns);
            if ($ns === '') continue;
            if ($id === $ns || strpos($id, $ns . ':') === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Masks the values of sensitive parameters (passwords, tokens) in a query string
     *
     * @param string $query raw query string
     * @return string query string with masked values
     */
    protected function redactQuery($query)
    {
        if ($query === '') return '';

        $parts = explode('&', $query);
        foreach ($parts as $i => $part) {
            $pos = strpos($part, '=');
            if ($pos === false) continue;

            $name = strtolower(urldecode(substr($part, 0, $pos)));
            $name = preg_replace('/\[.*$/', '', $name); // p[]=... counts as p
            if (in_array($name, self::SENSITIVE_PARAMS, true)) {
                $parts[$i] = substr($part, 0, $pos) . '=***';
            }
        }
        return implode('&', $parts);
    }

    /**
     * Prepares a value for the CSV log file
     *
     * Control characters (incl. line breaks and terminal escape sequences) are replaced,
     * the value is shortened, values that a spreadsheet would interpret as formula are
     * prefixed with an apostrophe and quotes are doubled.
     *
     * @param string $value
     * @return string quoted CSV field
     */
    protected function csvField($value)
    {
        // C0 controls, DEL and UTF-8 encoded C1 controls (U+0080 - U+009F)
        $value = preg_replace('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/', ' ', (string) $value);

        if (PhpString::strlen($value) > self::MAX_FIELD_LENGTH) {
            $value = PhpString::substr($value, 0, self::MAX_FIELD_LENGTH) . '...';
        }

        // formula characters, also after leading whitespace (tabs and CRs are already spaces here)
        if (preg_match('/^ *[=+\-@]/', $value)) {
            $value = "'" . $value;
        }
        return '"' . str_replace('"', '""', $value) . '"';
    }

    /**
     * This function logs the current request to dokuwiki.
     *
     * @return void
     */
    protected function _log()
    {
        global $conf;

        #Logger is enabled
        if ($this->getConf('enabled') === 1) {
            #-----------------------------------------------------------------------
            #
            #log dataset variable (empty)
            $log_dataset = "";

            #current timestamp
            $timestamp = time();

            #request values (may be missing, e.g. for requests without query string or user agent)
            $remote_addr = $_SERVER['REMOTE_ADDR'] ?? '';
            $query_string = $this->redactQuery($_SERVER['QUERY_STRING'] ?? '');
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

            #-----------------------------------------------------------------------
            #
            #Check date option
            if ($this->getConf('date') === 1) {
                $log_dataset .= ";" . $this->csvField(date("Y-m-d", $timestamp));
            }

            #Check time option
            if ($this->getConf('time') === 1) {
                $log_dataset .= ";" . $this->csvField(date("H:i:s", $timestamp));
            }

            #Check ip option
            if ($this->getConf('ip') === 1) {
                $log_dataset .= ";" . $this->csvField($remote_addr);
            }

            #Check user option
            if ($this->getConf('user') === 1) {
                $log_dataset .= ";" . $this->csvField($_SERVER['REMOTE_USER'] ?? '');
            }

            #Check pc name option gethostbyaddr
            if ($this->getConf('host_name') === 1) {
                $host_name = $remote_addr !== '' ? gethostbyaddr($remote_addr) : '';
                $log_dataset .= ";" . $this->csvField($host_name === false ? '' : $host_name);
            }

            #Check query string option
            if ($this->getConf('query_string') === 1) {
                $log_dataset .= ";" . $this->csvField($query_string);
            }

            #Check user agent option
            if ($this->getConf('user_agent') === 1) {
                $log_dataset .= ";" . $this->csvField($user_agent);
            }

            #-----------------------------------------------------------------------
            #
            #Remove the first delimiter (;)
            $log_dataset = substr($log_dataset, 1);

            #Check monthly option
            if ($this->getConf('monthly') === 1) {
                $log_filename = date("Y-m", $timestamp) . '.csv';
            } else {
                $log_filename = date("Y", $timestamp) . '.csv';
            }

            #-----------------------------------------------------------------------
            #
            #Save log dataset
            io_saveFile($conf['mediadir'] . '/admin/logs/' . $log_filename, "$log_dataset\n", true);
        }
    }
}
