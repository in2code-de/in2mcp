<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Model;

enum CheckStatus: string
{
    case Ok = 'OK';
    case Warning = 'WARNING';
    case Error = 'ERROR';
}
