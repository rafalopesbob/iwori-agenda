<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;

/**
 * Recriptografa com a APP_KEY atual tudo o que é gravado criptografado.
 *
 * Usado na troca da chave (DEPLOY.md, "Trocar a APP_KEY"): com a chave antiga
 * em APP_PREVIOUS_KEYS, o Laravel ainda lê os dados antigos; este comando os
 * regrava com a chave nova, e depois a antiga pode sair. Rodar de novo não faz
 * mal: o que já está na chave nova é só regravado.
 */
class ReencryptData extends Command
{
    /**
     * Colunas com o cast 'encrypted' nas models, por tabela.
     * Ao criar um campo criptografado novo, inclua aqui.
     *
     * @var array<string, array<int, string>>
     */
    public const COLUMNS = [
        'users' => ['google_access_token', 'google_refresh_token', 'whatsapp_token', 'whatsapp_pin'],
        'clients' => ['notes'],
        'client_sessions' => ['notes'],
        'charges' => ['notes'],
        'whatsapp_messages' => ['body'],
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'data:reencrypt';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recriptografa com a APP_KEY atual os campos criptografados (troca da chave com APP_PREVIOUS_KEYS)';

    /**
     * Execute the console command.
     */
    public function handle(Encrypter $encrypter): int
    {
        $updated = 0;
        $failures = 0;

        foreach (self::COLUMNS as $table => $columns) {
            DB::table($table)
                ->select(['id', ...$columns])
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($table, $columns, $encrypter, &$updated, &$failures) {
                    foreach ($rows as $row) {
                        $changes = [];

                        foreach ($columns as $column) {
                            if ($row->{$column} === null) {
                                continue;
                            }

                            try {
                                // Tenta a chave atual e as de APP_PREVIOUS_KEYS.
                                $plain = $encrypter->decryptString($row->{$column});
                            } catch (DecryptException) {
                                $failures++;
                                $this->warn("{$table} #{$row->id}, {$column}: não abre com nenhuma chave (APP_KEY e APP_PREVIOUS_KEYS).");

                                continue;
                            }

                            $changes[$column] = $encrypter->encryptString($plain);
                        }

                        // Direto na tabela: sem mexer em updated_at nem disparar observers.
                        if ($changes !== []) {
                            DB::table($table)->where('id', $row->id)->update($changes);
                            $updated++;
                        }
                    }
                });
        }

        $this->info("Recriptografados: {$updated} registros. Falhas: {$failures}.");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
