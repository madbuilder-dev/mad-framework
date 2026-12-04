<?php

declare(strict_types=1);

namespace Mad\Database;

use Illuminate\Database\MariaDbConnection;

/** Conexão MariaDB que sabe dividir a conexão com o banco. Só em uso com `mad.shared_connections` ligado. */
class MadMariaDbConnection extends MariaDbConnection
{
    use SharesPhysicalConnection;
}
