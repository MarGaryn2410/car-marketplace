@props(['user', 'size' => 'w-12 h-12'])

<img src="{{ $user->imageUrl() ?? '/dummy-profile-image.png' }}"
     alt="{{ $user->name }}"
     class="{{ $size }} rounded-full">