<?php
namespace App\Controllers;
use Core\Controller;
use App\Models\Video;
use App\Models\VideoConversion;
use App\Models\VODThumbnail;
use Core\Lib\FileSystem\Uploads;
use Core\Lib\Http\JsonResponse;
use Core\Services\AuthService;

/**
 * Undocumented class
 */
class VideoController extends Controller {
    use JsonResponse;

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
        if(!$this->request->isPost() || !$this->apiCsrfCheck()) {
            $this->jsonError('Reload the page and try again.', 403);
            return;
        }
        $video = $this->ownedVideo($video_id);
        if(!$video) {
            $this->jsonError('Video not found.', 404);
            return;
        }
        $this->jsonResponse(['conversion' => $operation($video)?->summary()]);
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

    public function indexAction(): void {
        $user = AuthService::currentUser();
        $videos = Video::findAllByUserId($user->id);
        $props = ['videos' => $videos];
        $this->view->renderJsx('video.Index', $props);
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
            $video->addErrorMessage('Choose an image for the thumbnail that is 5MB or smaller.');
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
            if($upload && $upload->validates() === true) {
                Video::uploadFile($video, $user->id, $upload);
                VideoConversion::start($video);
                redirect('video.create', [$video->id]);
            }
            
            if(!$upload) $video->addErrorMessage('You must choose a video to upload');
        }

        $props = [
            'video' => $video,
            'errors' => $video->getErrorMessages()
        ];
        $this->view->renderJsx('video.Upload', $props);
    }
}