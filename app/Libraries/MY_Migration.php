<?php

namespace App\Libraries;

class MY_Migration
{
    /**
     * Get the current migration version from the database.
     *
     * @return int
     */
    public static function get_current_version(): int
    {
        $db = \Config\Database::connect();

        if ($db->tableExists('migrations')) {
            $builder = $db->table('migrations');
            $builder->select('version')->orderBy('version', 'DESC')->limit(1);
            $row = $builder->get()->getRow();

            if ($row !== null && isset($row->version)) {
                return (int) $row->version;
            }
        }

        return 0;
    }

    /**
     * Check if the current migration is the latest.
     *
     * @return bool
     */
    public function is_latest(): bool
    {
        // This is a stub. Implement your logic here.
        return true;
    }
}
