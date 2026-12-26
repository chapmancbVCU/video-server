<?php
namespace App\Controllers;
use Core\Controller;
use App\Models\Video;
use App\Models\VODThumbnail;
use Core\Lib\FileSystem\Uploads;
use Core\Services\AuthService;

/**
 * Undocumented class
 */
class VideoController extends Controller {
    public function createAction(int $video_id): void {
        $video = Video::findById($video_id);
        $user = AuthService::currentUser();
        if(!$video || !$user || $video->user_id !== $user->id) {
            redirect('video.index');
            return;
        }
        
        if($this->request->isPost()) {
            $this->request->csrfCheck();
            $video->assign($this->request->get(), Video::whiteList, Video::WHITELIST);
            if($video->save()) {
                redirect('video.create', [$video->id]);
            }
        }
        $thumbnails = VODThumbnail::findByVideoId($video->id);
        $props = [
            'activeThumbnail' => VODThumbnail::findActiveThumbnail($video),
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

            if($upload) {
                Video::uploadFile($video, $user->id, $upload);
                redirect('video.create', [$video->id]);
            }
            
            $video->addErrorMessage('You must choose a video to upload');
        }

        $props = [
            'video' => $video,
            'errors' => $video->getErrorMessages()
        ];
        $this->view->renderJsx('video.Upload', $props);
    }
}