<?php

namespace App\Services;

use App\Models\CoursePost;
use Illuminate\Support\Facades\Storage;

class CoursePostService
{
    /**
     * Delete a course post with its images, comments, reactions and activity.
     */
    public function deletePost(CoursePost $post): void
    {
        // Delete post images
        foreach ($post->post_images as $cp_image) {

            $cp_image->image_comments->each(function ($img_comment) {
                $img_comment->liked()->detach();
                $img_comment->disliked()->detach();

                $img_comment->delete();
            });

            $cp_image->postImageLikes()->detach();
            $cp_image->postImageDislikes()->detach();

            Storage::disk('public')->delete('images/courses/posts/'.$cp_image->filename);
            $cp_image->delete();
        }

        // Delete post likes and dislikes
        $post->post_likes()->delete();
        $post->post_dislikes()->delete();

        // Delete post comments
        foreach ($post->post_comments as $comment) {
            // Delete comment images if any
            foreach ($comment->postCommentImages as $commentImage) {
                Storage::disk('public')->delete('images/courses/posts/comments/'.$commentImage->filename);
                $commentImage->delete();
            }

            $comment->comment_likes()->detach();
            $comment->comment_dislikes()->detach();

            $comment->delete();
        }

        // Delete the activity associated with the post
        $post->activity()->delete();
        // Finally, delete the post itself
        $post->delete();
    }
}
