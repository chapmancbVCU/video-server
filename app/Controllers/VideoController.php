<?php
namespace App\Controllers;
use Core\Controller;
use App\Models\Video;
use App\Models\VideoConversion;
use App\Models\VODThumbnail;
use App\Services\MediaStorage;
use Core\Lib\FileSystem\Uploads;
use Core\Lib\Http\JsonResponse;
use Core\Lib\Pagination\Pagination;
use Core\Router;
use Core\Services\AuthService;

/**
 * Undocumented class
 */
class VideoController extends Controller {
    use JsonResponse;

    /** Number of videos on each page of the list. */
    private const int VIDEOS_PER_PAGE = 12;

    /**
     * Cancels the conversion of a video.
     *
     * @param int $video_id The id of the video.
     * @return void
     */
    public function cancelAction(int $video_id): void {
        $this->changeConversion($video_id, function(Video $video): ?VideoConversion {
            VideoConversion::latest($video->id)?->cancel();
            return VideoConversion::latest($video->id);
        });
    }

    /**
     * Performs an operation for a video that belongs to the current user and 
     * responds with the status of its conversion.
     *
     * @param int $video_id The id of the video.
     * @param callable $operation Receives the video and returns the conversion.
     * @return void
     */
    private function changeConversion(int $video_id, callable $operation): void {
        $video = $this->videoForChange($video_id);
        if($video) $this->jsonResponse(['conversion' => $operation($video)?->summary()]);
    }

    /**
     * Responds with the status of the conversion of a video.
     *
     * @param int $video_id The id of the video.
     * @return void
     */
    public function conversionAction(int $video_id): void {
        $video = $this->ownedVideo($video_id);
        if(!$video) {
            $this->jsonError('Video not found.', 404);
            return;
        }
        $this->jsonResponse(['conversion' => VideoConversion::latest($video->id)?->summary()]);
    }

    /**
     * Converts a video that has not been converted.
     *
     * @param int $video_id The id of the video.
     * @return void
     */
    public function convertAction(int $video_id): void {
        $this->changeConversion($video_id, fn(Video $video) => VideoConversion::start($video));
    }

    public function createAction(int $video_id): void {
        $video = $this->ownedVideo($video_id);
        if(!$video) {
            redirect('video.index');
            return;
        }
        
        if($this->request->isPost()) {
            $this->request->csrfCheck();
            $video->assign($this->request->get(), Video::whiteList, Video::WHITELIST);
            // The request encodes characters such as quotes.  React does this when 
            // it displays them, so store the original text.
            $video->title = html_entity_decode((string)$video->title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $video->description = html_entity_decode((string)$video->description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Anything other than public or private leaves it unchanged.
            $visibility = $this->request->get('visibility');
            if($visibility === 'public') $video->is_public = 1;
            if($visibility === 'private') $video->is_public = 0;
            if($this->updateThumbnail($video) && $video->save()) {
                redirect('video.create', [$video->id]);
            }
        }
        $thumbnails = VODThumbnail::findByVideoId($video->id);
        $props = [
            'conversion' => VideoConversion::latest($video->id)?->summary(),
            'errors' => $video->getErrorMessages(),
            'thumbnails' => $thumbnails,
            'video' => $video,
        ];
        $this->view->renderJsx('video.Create', $props);
    }

    /**
     * Permanently deletes a video and its files.
     *
     * @param int $video_id The id of the video.
     * @return void
     */
    public function deleteAction(int $video_id): void {
        $video = $this->videoForChange($video_id);
        if(!$video) return;

        if(!$video->remove()) {
            $this->jsonError('The video could not be deleted.', 500);
            return;
        }
        flashMessage('success', 'The video was deleted.');
        $this->jsonResponse(['success' => true]);
    }

    /**
     * Lists videos that belong to the current user with the newest first.
     *
     * @return void
     */
    public function indexAction(): void {
        $user = AuthService::currentUser();
        $owner = ['conditions' => 'user_id = ?', 'bind' => [$user->id]];
        $pagination = Pagination::fromRequest($this->request, self::VIDEOS_PER_PAGE, Video::findTotal($owner));
        $videos = Video::find($pagination->paginationParams($owner['conditions'], $owner['bind'], 'id DESC'));

        $ids = array_column($videos, 'id');
        $thumbnails = VODThumbnail::activeForVideos($ids);
        $conversions = VideoConversion::latestForVideos($ids);
        $this->view->renderJsx('video.Index', [
            'canStream' => Router::hasAccess('Stream', 'index'),
            'pagination' => $pagination->toArray(),
            'storage' => MediaStorage::summary($user->id),
            'videos' => array_map(fn(Video $video) => [
                'id' => $video->id,
                'title' => $video->title,
                'length' => $video->length,
                'isLive' => $video->source === Video::LIVE,
                'isPublic' => (bool)$video->is_public,
                'created_at' => $video->created_at,
                'thumbnail' => ($thumbnails[$video->id] ?? null)?->url,
                'status' => ($conversions[$video->id] ?? null)?->status
            ], $videos)
        ]);
    }
    
    /**
     * Runs when the object is constructed.
     *
     * @return void
     */
    public function onConstruct(): void {
        $this->view->setLayout('default');
    }

    /**
     * Finds a video that belongs to the current user.
     *
     * @param int $video_id The id of the video.
     * @return Video|null The video, or null if it doesn't exist or belongs to 
     * someone else.
     */
    private function ownedVideo(int $video_id): ?Video {
        $video = Video::findById($video_id);
        $user = AuthService::currentUser();
        return $video && $user && $video->user_id === $user->id ? $video : null;
    }

    /**
     * Saves the thumbnail that was chosen with the form.
     *
     * @param Video $video The video, which receives any error messages.
     * @return bool False if the thumbnail can't be used, otherwise true.
     */
    private function updateThumbnail(Video $video): bool {
        $choice = $this->request->get('thumbnail');
        if($choice === '') return true;

        if($choice !== 'upload') {
            $thumbnail = VODThumbnail::findForVideo($video, (int)$choice);
            if(!$thumbnail) {
                $video->addErrorMessage('Choose a thumbnail from the list.');
                return false;
            }
            $thumbnail->activate();
            return true;
        }

        $upload = Uploads::handleUpload('thumbnailFile', VODThumbnail::class, env('S3_BUCKET'), '5MB', $video);
        if(!$upload) {
            // An error is already set if a file was sent but is not allowed.
            if(!$video->getErrorMessages()) $video->addErrorMessage('Choose an image for the thumbnail that is 5MB or smaller.');
            return false;
        }
        if($upload->validates() !== true) return false;

        if(!VODThumbnail::fromUpload($video, $upload->getFiles()[0]['tmp_name'])) {
            $video->addErrorMessage('The image could not be used.  Try a different one.');
            return false;
        }
        return true;
    }

    public function uploadAction(): void {
        $video = new Video();
        $user = AuthService::currentUser();
        if($this->request->isPost()) {
            $this->request->csrfCheck();

            $upload = Uploads::handleUpload(
                'videoName',
                Video::class,
                env('S3_BUCKET'),
                "500MB",
                $video
            );

            // Messages about files that are not allowed are added by handleUpload.
            $isValid = $upload && $upload->validates() === true;
            $problem = $isValid ? MediaStorage::problem($user->id, (int)$upload->getFiles()[0]['size']) : null;
            if($problem !== null) $video->addErrorMessage($problem);

            if($isValid && $problem === null) {
                Video::uploadFile($video, $user->id, $upload);
                VideoConversion::start($video);
                redirect('video.create', [$video->id]);
            }
            
            // An error is already set if a file was sent but is not allowed.
            if(!$upload && !$video->getErrorMessages()) $video->addErrorMessage('You must choose a video to upload');
        }

        $props = [
            'video' => $video,
            'errors' => $video->getErrorMessages(),
            'storage' => MediaStorage::summary($user->id)
        ];
        $this->view->renderJsx('video.Upload', $props);
    }

    /**
     * Displays a video that has been converted.  Anyone can watch public videos, 
     * and only the owner can watch private ones.
     *
     * @param int $video_id The id of the video.
     * @return void
     */
    public function watchAction(int $video_id): void {
        $video = Video::findById($video_id);
        $isOwner = $video && $this->ownedVideo($video->id) !== null;
        $conversion = $video && ($video->is_public || $isOwner) 
            ? VideoConversion::completeFor($video->id) 
            : null;
        if(!$conversion) {
            flashMessage('info', 'That video is not available.');
            redirect('home.index');
            return;
        }

        // Only what the page needs since anyone can see it.
        $this->view->renderJsx('video.Watch', [
            'canEdit' => $isOwner,
            'url' => $conversion->playbackUrl(),
            'video' => [
                'id' => $video->id,
                'title' => $video->title,
                'description' => $video->description,
                'isPublic' => (bool)$video->is_public,
                'created_at' => $video->created_at
            ]
        ]);
    }

    /**
     * Finds a video for a request that changes it.  Responds with an error if the 
     * request is not valid or the video does not belong to the current user.
     *
     * @param int $video_id The id of the video.
     * @return Video|null The video, or null if an error was sent.
     */
    private function videoForChange(int $video_id): ?Video {
        if(!$this->request->isPost() || !$this->apiCsrfCheck()) {
            $this->jsonError('Reload the page and try again.', 403);
            return null;
        }
        $video = $this->ownedVideo($video_id);
        if(!$video) $this->jsonError('Video not found.', 404);
        return $video;
    }
}
