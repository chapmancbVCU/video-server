<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Models\LiveStream;
use App\Models\Users;
use App\Models\Video;
use App\Models\VODThumbnail;
use Core\Controller;
use Core\Lib\Pagination\Pagination;
use Core\Services\AuthService;
use Core\Lib\Http\JsonResponse;
/**
 * Implements support for our Home controller.  Functions found in this class 
 * will support tasks related to the home page.
 */
class HomeController extends Controller {
    use JsonResponse;

    /** Number of videos on each page. */
    private const int VIDEOS_PER_PAGE = 12;

    /** 
     * The default action for this controller.  It lists videos for everyone and 
     * live streams for users who are logged in.
     * 
     * @return void
     */
    public function indexAction(): void {
        $user = AuthService::currentUser();
        $watchable = Video::watchable();
        $pagination = Pagination::fromRequest($this->request, self::VIDEOS_PER_PAGE, Video::findTotal($watchable));
        $videos = Video::find($pagination->paginationParams($watchable['conditions'], $watchable['bind'], 'id DESC'));
        $thumbnails = VODThumbnail::activeForVideos(array_column($videos, 'id'));

        $this->view->renderJsx('home.Index', [
            'isLoggedIn' => (bool)$user,
            'pagination' => $pagination->toArray(),
            'streams' => $user ? $this->liveStreams() : [],
            'videos' => array_map(fn(Video $video) => [
                'id' => $video->id,
                'title' => $video->title,
                'length' => $video->length,
                'created_at' => $video->created_at,
                'thumbnail' => ($thumbnails[$video->id] ?? null)?->url
            ], $videos)
        ]);
    }

    /**
     * Lists the users who are streaming.
     *
     * @return array The id of each stream and the name of its user.
     */
    private function liveStreams(): array {
        return array_map(function(LiveStream $stream): array {
            $user = Users::findById($stream->user_id);
            return ['id' => $stream->id, 'username' => $user ? $user->username : ''];
        }, LiveStream::findLive());
    }

    /**
     * Demonstration for an Ajax request.
     *
     * @return void
     */
    public function testAjaxAction(): void {
        $resp = ['success'=>true,'data'=>['id'=>23,'name'=>'Hello World','favorite_food'=>'bread']];
        $this->jsonResponse($resp);
    }
}