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

namespace FacturaScripts\Test\Plugins\BeplyPDFStudio {
    use FacturaScripts\Dinamic\Model\User;
    use FacturaScripts\Plugins\BeplyPDFStudio\Lib\BeplyToolProvider;
    use PHPUnit\Framework\TestCase;
    use ReflectionClass;
    use ReflectionMethod;

    require_once dirname(__DIR__) . '/Lib/BeplyToolProvider.php';

    final class SupportSessionToolProviderTest extends TestCase
    {
        private function makeUser(string $nick, bool $enabled = true, bool $admin = true): User
        {
            /** @var User $user */
            $user = (new ReflectionClass(User::class))->newInstanceWithoutConstructor();
            $user->nick = $nick;
            $user->admin = $admin;
            $user->enabled = $enabled;

            return $user;
        }

        private function makeActor(string $nick, ?object $user): object
        {
            return new class ($nick, $user) {
                public function __construct(private string $n, private ?object $u)
                {
                }

                public function nick(): string
                {
                    return $this->n;
                }

                public function can(string $p): bool
                {
                    return true;
                }

                public function user(): ?object
                {
                    return $this->u;
                }
            };
        }

        public function testReusesAuthenticatedSupportUserFromActor(): void
        {
            $support = $this->makeUser('support_saul', true, true);
            $ref = new ReflectionMethod(BeplyToolProvider::class, 'user');

            self::assertSame(
                $support,
                $ref->invoke(null, $this->makeActor('support_saul', $support)),
                'Must reuse authenticated support user from actor without User::load()'
            );
        }

        public function testRejectsDisabledMismatchedOrEmptyNickSupportUser(): void
        {
            $ref = new ReflectionMethod(BeplyToolProvider::class, 'user');

            $disabled = $this->makeUser('support_saul', false, true);
            self::assertNull(
                $ref->invoke(null, $this->makeActor('support_saul', $disabled)),
                'Disabled support user must be rejected'
            );

            $support = $this->makeUser('support_saul', true, true);
            self::assertNull(
                $ref->invoke(null, $this->makeActor('other_nick', $support)),
                'Mismatched nick must be rejected'
            );

            self::assertNull(
                $ref->invoke(null, $this->makeActor('', $support)),
                'Empty actor nick must be rejected'
            );
        }
    }
}
