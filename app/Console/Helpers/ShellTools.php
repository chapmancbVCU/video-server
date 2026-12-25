<?php
namespace App\Console\Helpers;
use Console\ConsoleCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
/**
 * 
 */
class ShellTools {
    public static function setFlags(Array $args, string $value) {
        if(strlen($value) < 2) {
            return array_merge($args, ['-'.$value]);
        }
        return array_merge($args, ['--'.$value]);
    }
}