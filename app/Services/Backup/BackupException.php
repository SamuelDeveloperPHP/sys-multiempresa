<?php

namespace App\Services\Backup;

/** Falha de backup com mensagem própria para mostrar a quem opera (sem dados sensíveis). */
class BackupException extends \RuntimeException
{
}
