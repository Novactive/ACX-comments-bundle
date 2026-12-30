<?php

/**
 * ACXCommentsBundle.
 *
 * @package   ACX\CommentsBundle
 *
 * @author    AlmaviaCX <dirtech.web@almaviacx.com>
 * @copyright 2026 Novactive
 * @license   https://github.com/Novactive/ACX-comments-bundle/blob/main/LICENSE MIT Licence
 */

declare(strict_types=1);

namespace ACX\CommentsBundle\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySqlPlatform;
use Doctrine\DBAL\Platforms\PostgreSqlPlatform;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Peut être relancée sans risque : ce qui existe déjà n'est pas modifié. */
final class InstallCommand extends Command
{
    protected static $defaultName = 'acx:comments:install';
    protected static $defaultDescription = 'Installe les commentaires : tables, routes, assets et, au choix, affichage dans un template';

    private const ROUTES = <<<'YAML'
        acx_comments:
            resource: '@ACXCommentsBundle/Resources/config/routes.yaml'

        YAML;

    private const SNIPPET = <<<'TWIG'
        {% if content is defined and content.id is defined %}
            {{ include('@ACXComments/embed.html.twig', { content_id: content.id }, with_context = false) }}
        {% endif %}

        TWIG;

    private Connection $connection;
    private string $projectDir;

    public function __construct(Connection $connection, string $projectDir)
    {
        parent::__construct();
        $this->connection = $connection;
        $this->projectDir = $projectDir;
    }

    protected function configure(): void
    {
        $this->addOption(
            'layout',
            null,
            InputOption::VALUE_REQUIRED,
            'Template où insérer les commentaires, ex. templates/themes/standard/pagelayout.html.twig'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Installation de ACX-comments-bundle');

        try {
            // Vérifié en premier, pour ne rien modifier si le chemin est faux.
            $layout = $this->resolveLayout($input->getOption('layout'));
            $io->writeln('Tables : ' . $this->createTables());
            $io->writeln('Routes : ' . $this->createRoutes());
            if ($layout !== null) {
                $io->writeln('Template : ' . $this->insertSnippet($layout));
            }
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $todo = [];
        if ($layout === null) {
            $todo[] = "Ajouter dans le pagelayout, si ce n'est pas déjà fait :\n\n" . self::SNIPPET;
        }
        $todo[] = 'Back-office : donner les policies "comments / moderate" et "comments / configure" aux rôles concernés.';
        $todo[] = 'Back-office : cocher les types de contenu dans Admin > Réglages des commentaires.';

        // Le cache est vidé en dernier : le conteneur courant n'est plus fiable ensuite.
        foreach (['assets:install' => ['--symlink' => true, '--relative' => true], 'cache:clear' => []] as $name => $arguments) {
            $commandInput = new ArrayInput($arguments);
            $commandInput->setInteractive(false);
            if ($this->getApplication()->find($name)->run($commandInput, $output) !== Command::SUCCESS) {
                $io->error(sprintf('La commande "%s" a échoué. Corriger puis relancer l\'installation.', $name));

                return Command::FAILURE;
            }
        }

        $io->success('Installation terminée.');
        $io->section('Reste à faire');
        $io->listing($todo);

        return Command::SUCCESS;
    }

    private function createTables(): string
    {
        $platform = $this->connection->getDatabasePlatform();
        if ($platform instanceof MySqlPlatform) {
            $file = 'mysql.sql';
        } elseif ($platform instanceof PostgreSqlPlatform) {
            $file = 'postgresql.sql';
        } else {
            throw new \RuntimeException('Base non prise en charge : MySQL, MariaDB ou PostgreSQL requis.');
        }

        $schemaManager = $this->connection->getSchemaManager();
        $missing = array_filter(
            ['acx_comment', 'acx_comment_setting', 'acx_comment_option'],
            static fn (string $table): bool => !$schemaManager->tablesExist([$table])
        );

        $sql = (string) file_get_contents(__DIR__ . '/../Resources/sql/' . $file);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            if (preg_match('/^CREATE (?:TABLE|INDEX \w+ ON) (\w+)/', $statement, $match) && in_array($match[1], $missing, true)) {
                $this->connection->executeStatement($statement);
            }
        }

        $upgraded = false;
        // Tables créées par la version 2.0 ou 2.1.
        if (!isset($schemaManager->listTableColumns('acx_comment')['akismet_data'])) {
            $this->connection->executeStatement('ALTER TABLE acx_comment ADD COLUMN akismet_data TEXT DEFAULT NULL');
            $upgraded = true;
        }
        if (in_array('acx_comment_setting', $missing, true) && $schemaManager->tablesExist(['acx_comment_content_type'])) {
            $this->connection->executeStatement(
                "INSERT INTO acx_comment_setting (site_access, content_type_id, enabled) SELECT '', content_type_id, enabled FROM acx_comment_content_type"
            );
            $upgraded = true;
        }

        if ($missing) {
            return 'créées (' . implode(', ', $missing) . ')';
        }

        return $upgraded ? 'mises à jour' : 'déjà présentes';
    }

    private function createRoutes(): string
    {
        $path = $this->projectDir . '/config/routes/acx_comments.yaml';
        if (is_file($path)) {
            return 'déjà déclarées';
        }
        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0777, true)) {
            throw new \RuntimeException('Impossible de créer le dossier config/routes.');
        }
        $this->write($path, self::ROUTES);

        return 'config/routes/acx_comments.yaml créé';
    }

    private function resolveLayout(?string $layout): ?string
    {
        if ($layout === null) {
            return null;
        }
        $path = $layout[0] === '/' ? $layout : $this->projectDir . '/' . $layout;
        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('Template introuvable : %s', $path));
        }
        if ($this->findPosition((string) file_get_contents($path)) === null) {
            throw new \RuntimeException('Aucun </main>, <footer> ou </body> dans ce template : ajouter le bloc à la main.');
        }

        return $path;
    }

    private function insertSnippet(string $path): string
    {
        $template = (string) file_get_contents($path);
        if (strpos($template, '@ACXComments/embed.html.twig') !== false) {
            return 'bloc déjà présent';
        }

        $this->write($path, substr_replace($template, self::SNIPPET, (int) $this->findPosition($template), 0));

        return 'bloc ajouté dans ' . $path;
    }

    /** Avant </main>, sinon avant <footer>, sinon avant </body>. */
    private function findPosition(string $template): ?int
    {
        foreach (['~^[ \t]*</main>~mi', '~</main>~i', '~^[ \t]*<footer\b~mi', '~<footer\b~i', '~^[ \t]*</body>~mi', '~</body>~i'] as $pattern) {
            if (preg_match($pattern, $template, $match, PREG_OFFSET_CAPTURE)) {
                return $match[0][1];
            }
        }

        // Déjà installé dans un template sans balise repère.
        return strpos($template, '@ACXComments/embed.html.twig') !== false ? 0 : null;
    }

    private function write(string $path, string $content): void
    {
        if (@file_put_contents($path, $content) === false) {
            throw new \RuntimeException(sprintf('Écriture impossible : %s', $path));
        }
    }
}
