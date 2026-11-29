import { HttpClient } from '@angular/common/http';
import { Component, inject } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { sendContactEmail } from '../../contact-delivery';

@Component({
  selector: 'app-contacto-component',
  standalone: true,
  imports: [ReactiveFormsModule],
  templateUrl: './contacto-component.component.html',
  styleUrl: './contacto-component.component.scss'
})
export class ContactoComponent {
  private readonly http = inject(HttpClient);
  private readonly formBuilder = inject(FormBuilder).nonNullable;
  private readonly hasText = Validators.pattern(/\S/);

  readonly contactForm = this.formBuilder.group({
    nombre: ['', [Validators.required, this.hasText, Validators.maxLength(80)]],
    apellidos: ['', [Validators.required, this.hasText, Validators.maxLength(100)]],
    email: ['', [Validators.required, Validators.email, Validators.maxLength(254)]],
    telefono: ['', [Validators.required, this.hasText, Validators.maxLength(40)]],
    disponibilidad: ['', [Validators.required, this.hasText, Validators.maxLength(240)]],
    motivo: ['', Validators.maxLength(3000)],
    terapia: ['', Validators.required]
  });

  readonly therapyOptions = [
    { value: 'anterior', label: 'Sí, he hecho terapia anteriormente' },
    { value: 'nunca', label: 'Todavía no he hecho terapia' },
    { value: 'actual', label: 'Estoy haciendo terapia actualmente' }
  ];

  readonly emailEnabled = sendContactEmail;
  submitted = false;
  submission: 'idle' | 'sending' | 'success' | 'error' = 'idle';

  async send(formElement: HTMLFormElement): Promise<void> {
    if (this.submission === 'sending') return;

    this.submission = 'idle';
    this.submitted = true;

    if (this.contactForm.invalid) {
      formElement.querySelector<HTMLElement>('input.ng-invalid, textarea.ng-invalid')?.focus();
      return;
    }

    if (this.emailEnabled) {
      this.submission = 'sending';

      try {
        const response = await firstValueFrom(this.http.post<{ delivery: string }>(
          'api/contacto.php',
          this.contactForm.getRawValue()
        ));

        if (response.delivery !== 'sent') {
          this.submission = 'error';
          return;
        }
      } catch {
        this.submission = 'error';
        return;
      }
    }

    this.contactForm.reset();
    this.submitted = false;
    this.submission = 'success';
  }
}
