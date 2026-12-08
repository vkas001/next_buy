import { apiRequest } from '@/src/lib/api/client';

export async function uploadUserProfilePicture(userId: string, pickerResult: any) {
    try {
        if (!pickerResult.assets || pickerResult.assets.length === 0) {
            throw new Error('No image selected.');
        }

        const asset = pickerResult.assets[0];

        const formData = new FormData();
        formData.append('file', {
            uri: asset.uri,
            name: asset.fileName || `profile_${userId}.jpg`,
            type: asset.type || 'image/jpeg',
        } as any);

        const uploaded = await apiRequest<any>('/profile/picture', { method: 'POST', body: formData });
        return uploaded;
    } catch (error: any) {
        throw new Error(error.message || 'Failed to upload profile picture.');
    }
}

export async function getUserProfilePictureUrl(fileId: string) {
    try {
        if (!fileId) return null;
        return fileId;
    } catch (error) {
        console.error('Error fetching preview URL:', error);
        return null;
    }
}
