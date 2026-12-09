// HU-057: Registrar estudiante con beneficio
export interface StudentBenefit {
  id_beneficio: number
  id_examen: number
  id_estudiante: number
  registrado_en: string
}

export interface StudentBenefitCreated {
  data: StudentBenefit
  mensaje: string
}
