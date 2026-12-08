
<?php

use Illuminate\Support\Str;
use Spatie\Image\Enums\ImageDriver;
use Spatie\Image\Image;

function uploadBase64($image, $imageName, $target, $collection, $property = null, $propertyValue = null)
{
    if (empty($image)) {
        return null;
    }
    if (preg_match('/^data:image\/(\w+);base64,/', $image, $matches)) {
        $path = sys_get_temp_dir().'/temp/';
        if (! file_exists($path)) {
            mkdir($path, 0777, true);
        }
        $extension = $matches[1];
        $base64Image = $image;
        $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $base64Image));
        $tempImageName = uniqid().'.jpg';
        $imagePath = $path.$tempImageName;
        file_put_contents($imagePath, $imageData);
        $img = Image::useImageDriver(ImageDriver::Gd)->loadFile($imagePath);
        $img
            ->optimize()
            ->save($path.$tempImageName.'.webp');
        $optimizedImage = $path.$imageName.'.webp';
        $img->save($optimizedImage);

        $media = $target->addMedia($optimizedImage)
            ->usingName(Str::slug($imageName));

        if ($property && $propertyValue) {
            $media->withCustomProperties([$property => $propertyValue]);
        }

        $media->toMediaCollection($collection);
        if (file_exists($imagePath)) {
            unlink($imagePath);
        }
        $photoUrl = $target->getFirstMediaUrl('photo');

        return $photoUrl;
    }

    return null;
}
