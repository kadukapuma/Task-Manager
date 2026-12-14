<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tasks accepted from client requests used to get a "---\nClient request #N
 * from ..." footer appended to their description. The requester details now
 * show in their own section, so strip that footer from existing tasks.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tasks = DB::table('tasks')
            ->join('client_requests', 'client_requests.task_id', '=', 'tasks.id')
            ->where('tasks.description', 'like', '%---%Client request #%')
            ->select('tasks.id', 'tasks.description', 'client_requests.id as request_id')
            ->get();

        foreach ($tasks as $task) {
            $marker = "---\nClient request #{$task->request_id} from ";
            $position = strrpos(str_replace("\r\n", "\n", $task->description), $marker);

            if ($position === false) {
                continue;
            }

            $clean = trim(substr(str_replace("\r\n", "\n", $task->description), 0, $position));

            DB::table('tasks')->where('id', $task->id)->update([
                'description' => $clean === '' ? null : $clean,
            ]);
        }
    }

    public function down(): void
    {
        // The footer duplicated data still held on client_requests; nothing to restore.
    }
};
