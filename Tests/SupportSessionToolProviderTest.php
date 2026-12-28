<?php

declare(strict_types=1);

/**
 * BEP-5638 — BeplyPDFStudio BeplyToolProvider reutiliza el User ya autenticado del actor en
 * sesión de soporte sin recargarlo por User::load().
 */

namespace FacturaScripts\Dinamic\Model {
    if (!class_exists(User::class)) {
        class User
        {
            public string $nick = '';
            public bool $admin = false;
            public bool $enabled = true;
            public ?int $idempresa = 1;

            public function load($code): bool
            {
                return false;
            }

            public function can(string $page, string $permission = 'access'): bool
            {
                return $this->admin;
            }
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/Lib/BeplyToolProvider.php';

    use FacturaScripts\Dinamic\Model\User;
    use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyToolProvider;

    function check(bool $cond, string $msg): void
    {
        if (!$cond) {
            fwrite(STDERR, "FAIL: {$msg}\n");
            exit(1);
        }
    }

    $support = new User();
    $support->nick = 'support_saul';
    $support->admin = true;
    $support->enabled = true;

    check(false === (new User())->load('support_saul'), 'User::load() must hide support_saul');

    $makeActor = static fn(string $nick, ?object $user): object => new class ($nick, $user) {
        public function __construct(private string $n, private ?object $u) {}
        public function nick(): string { return $this->n; }
        public function can(string $p): bool { return true; }
        public function user(): ?object { return $this->u; }
    };

    $ref = new ReflectionMethod(BeplyToolProvider::class, 'user');
    check($ref->invoke(null, $makeActor('support_saul', $support)) === $support, 'Must reuse authenticated support user from actor');

    $disabled = clone $support;
    $disabled->enabled = false;
    check($ref->invoke(null, $makeActor('support_saul', $disabled)) === null, 'Disabled support user must be rejected');
    check($ref->invoke(null, $makeActor('other_nick', $support)) === null, 'Mismatched nick must be rejected');
    check(false === (new User())->load('support_saul'), 'User::load() must keep hiding support_saul');

    fwrite(STDOUT, "BeplyPDFStudio SupportSessionToolProviderTest OK\n");
}
