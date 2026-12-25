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
        $this->setName('video:upload:show')
            ->setDescription('Shows contents of uploads directory')
            ->setHelp('php console video:upload:show')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'null')
            ->addOption('all', 'a', InputOption::VALUE_NONE, 'do not ignore entries starting with .')
            ->addOption('human-readable', 'p', InputOption::VALUE_NONE, 'with -l and -s, print sizes like 1K 234M 2G etc.')
            ->addOption('long', 'l', InputOption::VALUE_NONE, 'use a long listing format');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        Shell::path('/srv/media/uploads/user_1/d0db014877fa2e79341d783175162068/')
            ->timeout(60)
            ->idleTimeout(120)
            ->run(['ffmpeg', '-hide_banner', '-nostdin', '-y', '-i', 'd0db014877fa2e79341d783175162068.mp4', 'd0db014877fa2e79341d783175162068.mov'])
            ->throw();
        $path = '/srv/media/uploads';
        $user = $this->getOption('user');
        if($user) $path .= DS . 'user_' . $user;
        $args = ['ls', $path];
        
        if($this->getOption('all')) {
            $args = ShellTools::setFlags($args, 'a');
        }
        if($this->getOption('human-readable')) {
            $args = ShellTools::setFlags($args, 'human-readable');
        }
        if($this->getOption('long')) {
            $args = ShellTools::setFlags($args, 'l');
        }

        $result = Shell::run($args);
        
        if($result->successful()) {
            echo $result->output();
            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}