<?php

namespace App\Notifications;
use App\Models\Payment;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

use Illuminate\Support\HtmlString;  
use Illuminate\Support\Facades\URL;

class StudentRegisteredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Reintentos automáticos si el envío falla (ej: SMTP caído).
     */
    public int $tries = 3;

    /** @var array<int, int> Segundos de espera entre reintentos */
    public array $backoff = [60, 300];

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public Student $student,
        public Payment $payment
    )
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {

        // Firma RELATIVA (path+query): valida en cualquier host/puerto/esquema.
        // Se antepone el origen actual para que el botón del correo sea un enlace absoluto.
        $setPassPath = URL::temporarySignedRoute(
            'password.set',
            now()->addDays(7),
            ['user' => $notifiable->id],
            absolute: false,
        );

        $root = rtrim(request()->getSchemeAndHttpHost() ?: rtrim(config('app.url'), '/'), '/');
        $setPassUrl = $root.$setPassPath;

        //generar de pdf en memoria
        $receiptPdf = Pdf::loadView('pdf.recibo', [
            'student' => $this->student,
            'payment' => $this->payment,
            ])->output();

        $certificatePdf = Pdf::loadView('pdf.inscripcion', [
            'student' => $this->student,
        ])->output();

        /* return (new MailMessage)
            ->line('The introduction to the notification.')
            ->action('Notification Action', url('/'))
            ->line('Thank you for using our application!') */

        return (new MailMessage)
            ->subject('¡Bienvenido a Danzas Tricolor! - Completa tu Registro')
            ->greeting("¡Hola, {$notifiable->name}!")
            ->line("Se ha registrado exitosamente la inscripción del alumno {$this->student->first_name} {$this->student->last_name}.")
            ->line('Adjunto a este correo encontrarás el Recibo de Pago y la Constancia de Inscripción en formato PDF.')
            ->line('Por favor, haz clic en el siguiente botón para establecer tu contraseña de acceso al sistema y firmar digitalmente el Manifiesto de Normativa Interna:')
            ->action('Establecer Contraseña y Aceptar Manifiesto', new HtmlString($setPassUrl))
            ->attachData($receiptPdf, 'Recibo_Inscripcion.pdf', ['mime' => 'application/pdf'])
            ->attachData($certificatePdf, 'Constancia_Inscripcion.pdf', ['mime' => 'application/pdf']);
    }
    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
