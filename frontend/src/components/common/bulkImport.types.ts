export interface ImportPreview {
  total_rows: number
  valid_rows: number
  invalid_rows: number
}

export interface ImportResultBase {
  imported: boolean
  invalid_rows: number
}