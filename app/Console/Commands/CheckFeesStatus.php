<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('fees:check-status')]
#[Description('Command description')]
class CheckFeesStatus extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        //
    }
}
