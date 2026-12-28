<?php
namespace App\Controllers;

use App\Jobs\ImportRecording;
use App\Models\LiveStream;
use App\Models\StreamKey;
use App\Models\Users;
use Core\Controller;
use Core\Lib\Http\JsonResponse;
use Core\Lib\Queue\QueueManager;
use Core\Lib\Utilities\Env;
use Core\Services\AuthService;

/**
 * Supports live streams.  Users need the Streamer ACL.  Nginx uses publish, done, 
 * and recorded.  See docs/live-streams.md.
 */
class StreamController extends Controller {
    use JsonResponse;

    /** The ACL that allows a user to stream. */
    public const ACL = 'Streamer';

    /**
     * Nginx uses this when a stream ends.
     *
     * @return void
     */
    public function doneAction(): void {
        if(!$this->isFromNginx()) return;
        LiveStream::findByName((string)$this->request->get('name'))?->end();
    }

    /**
     * Displays instructions for streaming and the current stream.
     *
     * @return void
     */
    public function indexAction(): void {
        $user = AuthService::currentUser();
        $this->view->renderJsx('stream.Index', [
            'hasKey' => StreamKey::forUser($user->id) !== null,
            'server' => 'rtmp://' . parse_url(Env::get('APP_DOMAIN'), PHP_URL_HOST) . '/live',
            'stream' => LiveStream::currentFor($user->id)?->summary()
        ]);
    }

    /**
     * Determines if a request is from Nginx on this server.  Responds with an 
     * error if it is not.
     *
     * @return bool True if it is from this server, otherwise false.
     */
    private function isFromNginx(): bool {
        $address = $_SERVER['REMOTE_ADDR'] ?? '';
        $isLocal = in_array($address, ['127.0.0.1', '::1'], true) 
            || ($address !== '' && $address === ($_SERVER['SERVER_ADDR'] ?? null));

        // A proxy on this server would make every request appear to be local.
        if($isLocal && !isset($_SERVER['HTTP_X_FORWARDED_FOR']) && $this->request->isPost()) return true;
        http_response_code(403);
        return false;
    }

    /**
     * Creates a new stream key and responds with it.
     *
     * @return void
     */
    public function keyAction(): void {
        if(!$this->request->isPost() || !$this->apiCsrfCheck()) {
            $this->jsonError('Reload the page and try again.', 403);
            return;
        }
        $this->jsonResponse(['key' => StreamKey::createFor(AuthService::currentUser()->id)]);
    }

    /**
     * Nginx uses this to check the stream key.  Any response other than a redirect 
     * rejects the stream.
     *
     * @return void
     */
    public function publishAction(): void {
        if(!$this->isFromNginx()) return;

        $userId = StreamKey::findUserId((string)$this->request->get('name'));
        $user = $userId === null ? false : Users::findById($userId);
        // Checked each time so that removing the ACL takes effect immediately.
        if(!$user || $user->deleted || $user->inactive || !$user->hasAcl(self::ACL)) {
            warning('A live stream was rejected.' . ($user ? " User: {$user->id}" : ''));
            http_response_code(403);
            return;
        }

        // Continues under a different name so that viewers never see the key.
        $stream = LiveStream::begin($user->id);
        header('Location: rtmp://127.0.0.1:1936/show/' . $stream->name, true, 302);
    }

    /**
     * Nginx uses this when the recording of a stream is ready.
     *
     * @return void
     */
    public function recordedAction(): void {
        if(!$this->isFromNginx()) return;

        // Only the name is used, so files outside of the directory are ignored.
        $file = basename((string)$this->request->get('path'));
        $stream = LiveStream::findByName((string)$this->request->get('name'));
        if(!$stream || !str_starts_with($file, $stream->name) || !is_file(ImportRecording::path($file))) return;

        $stream->end();
        $job = new ImportRecording(['stream_id' => $stream->id, 'file' => $file]);
        (new QueueManager())->push($job->toPayload());
    }

    /**
     * Responds with the current stream.
     *
     * @return void
     */
    public function statusAction(): void {
        $this->jsonResponse(['stream' => LiveStream::currentFor(AuthService::currentUser()->id)?->summary()]);
    }

    /**
     * Displays a live stream.  The ACL file only allows users who are logged in.
     *
     * @param int $stream_id The id of the stream.
     * @return void
     */
    public function watchAction(int $stream_id): void {
        $stream = LiveStream::findById($stream_id);
        if(!AuthService::currentUser() || !$stream || !$stream->isLive()) {
            flashMessage('info', 'That live stream has ended.');
            redirect('home.index');
            return;
        }

        $user = Users::findById($stream->user_id);
        $this->view->renderJsx('stream.Watch', [
            'url' => $stream->playbackUrl(),
            'username' => $user ? $user->username : ''
        ]);
    }
}
