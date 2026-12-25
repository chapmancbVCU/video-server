<?php
namespace App\Console\Commands;

use Console\ConsoleCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Console\Console\Helpers\Tools;
use Console\Helpers\Tools as HelpersTools;
use Console\Shell\Shell;

/**
 * Command for clearing uploads
 */
class ClearUploadsCommand extends ConsoleCommand {
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('video:uploads:clear')
            ->setDescription('Removes or previews uploaded videos to be removed')
            ->setHelp('php console video:clear')
            ->addOption('preview', null, InputOption::VALUE_NONE, 'Preview contents before removal')
            ->addOption('refresh', null, InputOption::VALUE_NONE, 'Perform migrate refresh');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        if(HelpersTools::isProduction()) {
            console_warning("video:uploads:clear cannot be ran in production mode");
            return self::SUCCESS;
        }

        $preview = $this->getOption('preview');
        if($preview) {
            $result = Shell::interactive()->run('sudo -u www-data find /srv/media/uploads -mindepth 1');
        } else {
            $result = Shell::interactive()->run('sudo -u www-data find /srv/media/uploads -mindepth 1 -delete');
        }

        if($result->successful() && $preview) echo $result->output();


        if($this->getOption('refresh')) {
            $result = Shell::run('php console migrate:refresh');
            echo $result->output();
        }
        return self::SUCCESS;
    }
}