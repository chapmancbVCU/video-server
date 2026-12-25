<?php
namespace App\Console\Commands;

use Console\ConsoleCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Console\Shell\Shell;
use App\Console\Helpers\ShellTools;
/**
 * Wrapper for `ls /srv/media/uploads`.
 */
class ShowUploadsCommandCommand extends ConsoleCommand {
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('video:uploads:show')
            ->setDescription('Shows contents of uploads directory')
            ->setHelp('php console video:upload:show')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'null')
            ->addOption('all', 'a', InputOption::VALUE_NONE, 'do not ignore entries starting with .')
            ->addOption('human-readable', 'r', InputOption::VALUE_NONE, 'with -l and -s, print sizes like 1K 234M 2G etc.')
            ->addOption('long', 'l', InputOption::VALUE_NONE, 'use a long listing format');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        $path = '/srv/media/uploads';
        $user = $this->getOption('user');
        if($user) $path .= DS . 'user_' . $user;
        $args = ['ls', $path];
        
        if($this->getOption('all')) {
            $args = Shell::setFlags($args, 'a');
        }
        if($this->getOption('human-readable')) {
            $args = Shell::setFlags($args, 'human-readable');
        }
        if($this->getOption('long')) {
            $args = Shell::setFlags($args, 'l');
        }

        $result = Shell::run($args);
        
        if($result->successful()) {
            echo $result->output();
            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}