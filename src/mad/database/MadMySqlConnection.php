<?php

declare(strict_types=1);

namespace Mad\Database;

use Illuminate\Database\MySqlConnection;

/** Conexão MySQL que sabe dividir a conexão com o banco. Só em uso com `mad.shared_connections` ligado. */
class MadMySqlConnection extends MySqlConnection
{
    use SharesPhysicalConnection;
}
