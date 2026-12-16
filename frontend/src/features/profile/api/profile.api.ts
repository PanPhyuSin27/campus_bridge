import { http } from '@/services/http'
import type {
  AvatarUploadResponse,
  ChangePasswordPayload,
  UpdateBioResponse,
} from '../interfaces/profile.interface'

export const profileApi = {
  async uploadAvatar(file: File): Promise<AvatarUploadResponse['data']> {
    const formData = new FormData()
    formData.append('avatar', file)

    const response = await http.post<AvatarUploadResponse>(
      '/profile/avatar',
      formData,
    )

    return response.data.data
  },

  async removeAvatar(): Promise<void> {
    await http.delete('/profile/avatar')
  },

  async updateBio(bio: string): Promise<string | null> {
    const response = await http.put<UpdateBioResponse>('/profile', { bio })

    return response.data.data.bio
  },

  async changePassword(payload: ChangePasswordPayload): Promise<void> {
    await http.put('/profile/password', payload)
  },

  async verifyCurrentPassword(currentPassword: string): Promise<void> {
    await http.post('/profile/password/verify', {
      current_password: currentPassword,
    })
  },
}
